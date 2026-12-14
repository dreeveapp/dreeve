package main

import (
	"bytes"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"os"
	"slices"
	"time"

	"github.com/muktihari/fit/decoder"
	"github.com/muktihari/fit/encoder"
	"github.com/muktihari/fit/kit/datetime"
	"github.com/muktihari/fit/profile/basetype"
	"github.com/muktihari/fit/profile/filedef"
	"github.com/muktihari/fit/profile/mesgdef"
	"github.com/muktihari/fit/profile/typedef"
	"github.com/muktihari/fit/proto"
)

const hrEventTimestampFieldNum = 9

type outLeg struct {
	Sport string `json:"sport"`
	Fit   []byte `json:"fit"`
}

func runSplit(r io.Reader) error {
	data, err := io.ReadAll(r)
	if err != nil {
		return fmt.Errorf("read input: %w", err)
	}

	activity, err := decodeActivity(data)
	if errors.Is(err, decoder.ErrCRCChecksumMismatch) {
		fmt.Fprintf(os.Stderr, "fit-tool: warning: %v; retrying without checksum validation\n", err)
		activity, err = decodeActivity(data, decoder.WithIgnoreChecksum())
	}
	if err != nil {
		return err
	}

	out, err := split(activity)
	if err != nil {
		return err
	}

	if _, err := out.WriteTo(os.Stdout); err != nil {
		return fmt.Errorf("write output: %w", err)
	}

	return nil
}

func decodeActivity(data []byte, opts ...decoder.Option) (*filedef.Activity, error) {
	dec := decoder.New(bytes.NewReader(data), opts...)

	activity := filedef.NewActivity()
	for dec.Next() {
		fit, err := dec.Decode()
		if err != nil {
			return nil, fmt.Errorf("decode: %w", err)
		}

		for _, mesg := range fit.Messages {
			activity.Add(mesg)
		}
	}

	return activity, nil
}

func split(activity *filedef.Activity) (*bytes.Buffer, error) {
	out := new(bytes.Buffer)

	var sessions []*mesgdef.Session
	sports := map[typedef.Sport]bool{}
	for _, session := range activity.Sessions {
		if session.Sport == typedef.SportTransition || session.Sport == typedef.SportInvalid {
			continue
		}
		sessions = append(sessions, session)
		sports[session.Sport] = true
	}

	if len(sports) < 2 {
		return out, nil
	}

	for _, session := range sessions {
		if session.StartTime.IsZero() || session.TotalElapsedTime == basetype.Uint32Invalid {
			return nil, errors.New("session without start_time or total_elapsed_time")
		}
	}

	slices.SortStableFunc(sessions, func(a, b *mesgdef.Session) int {
		return a.StartTime.Compare(b.StartTime)
	})

	enc := json.NewEncoder(out)
	hrPerLeg := splitHeartRate(activity.HRs, sessions)
	for index, session := range sessions {
		fit := buildLeg(activity, sessions, index).ToFIT(nil)
		for _, hr := range hrPerLeg[index] {
			fit.Messages = append(fit.Messages, hr.ToMesg(nil))
		}

		encoded := new(bytes.Buffer)
		if err := encoder.New(encoded, encoder.WithProtocolVersion(proto.V2)).Encode(&fit); err != nil {
			return nil, fmt.Errorf("encode: %w", err)
		}

		if err := enc.Encode(outLeg{Sport: session.Sport.String(), Fit: encoded.Bytes()}); err != nil {
			return nil, fmt.Errorf("encode json: %w", err)
		}
	}

	return out, nil
}

func legAt(sessions []*mesgdef.Session, t time.Time) int {
	for i := len(sessions) - 1; i >= 0; i-- {
		start := sessions[i].StartTime
		end := start.Add(time.Duration(sessions[i].TotalElapsedTime) * time.Millisecond)
		if !t.Before(start) && !t.After(end) {
			return i
		}
	}

	return -1
}

func within[T any](messages []T, timeOf func(T) time.Time, inLeg func(time.Time) bool) []T {
	return slices.DeleteFunc(slices.Clone(messages), func(message T) bool {
		return !inLeg(timeOf(message))
	})
}

func buildLeg(activity *filedef.Activity, sessions []*mesgdef.Session, index int) *filedef.Activity {
	session := sessions[index]
	inLeg := func(t time.Time) bool { return legAt(sessions, t) == index }

	records := within(activity.Records, func(m *mesgdef.Record) time.Time { return m.Timestamp }, inLeg)
	startDistance := basetype.Uint32Invalid
	for i, record := range records {
		if record.Distance == basetype.Uint32Invalid {
			continue
		}
		if startDistance == basetype.Uint32Invalid {
			startDistance = record.Distance
		}
		shifted := *record
		shifted.Distance -= min(startDistance, record.Distance)
		records[i] = &shifted
	}

	leg := &filedef.Activity{
		FileId:            activity.FileId,
		DeveloperDataIds:  activity.DeveloperDataIds,
		FieldDescriptions: activity.FieldDescriptions,
		DeviceInfos:       activity.DeviceInfos,
		Sports:            activity.Sports,
		ZonesTargets:      activity.ZonesTargets,
		Workouts:          activity.Workouts,
		WorkoutSteps:      activity.WorkoutSteps,
		SplitSummaries:    activity.SplitSummaries,
		Sessions:          []*mesgdef.Session{session},
		Activity: mesgdef.NewActivity(nil).
			SetTimestamp(session.Timestamp).
			SetTotalTimerTime(session.TotalTimerTime).
			SetNumSessions(1).
			SetType(typedef.ActivityManual).
			SetEvent(typedef.EventActivity).
			SetEventType(typedef.EventTypeStop),
		Records:      records,
		Laps:         within(activity.Laps, func(m *mesgdef.Lap) time.Time { return m.StartTime }, inLeg),
		Lengths:      within(activity.Lengths, func(m *mesgdef.Length) time.Time { return m.StartTime }, inLeg),
		Events:       within(activity.Events, func(m *mesgdef.Event) time.Time { return m.Timestamp }, inLeg),
		Splits:       within(activity.Splits, func(m *mesgdef.Split) time.Time { return m.StartTime }, inLeg),
		TimeInZones:  within(activity.TimeInZones, func(m *mesgdef.TimeInZone) time.Time { return m.Timestamp }, inLeg),
		SegmentLaps:  within(activity.SegmentLaps, func(m *mesgdef.SegmentLap) time.Time { return m.StartTime }, inLeg),
		GpsMetadatas: within(activity.GpsMetadatas, func(m *mesgdef.GpsMetadata) time.Time { return m.Timestamp }, inLeg),
	}

	for _, mesg := range activity.UnrelatedMessages {
		timestamp := mesg.FieldByNum(proto.FieldNumTimestamp)
		if timestamp == nil || inLeg(datetime.ToTime(timestamp.Value.Uint32())) {
			leg.UnrelatedMessages = append(leg.UnrelatedMessages, mesg)
		}
	}

	return leg
}

func splitHeartRate(messages []*mesgdef.Hr, sessions []*mesgdef.Session) [][]*mesgdef.Hr {
	legs := make([][]*mesgdef.Hr, len(sessions))

	var anchor *mesgdef.Hr
	for _, hr := range messages {
		isAnchor := !hr.Timestamp.IsZero() && len(hr.EventTimestamp) == 1
		if isAnchor {
			anchor = hr
		}
		if anchor == nil || len(hr.EventTimestamp) == 0 {
			continue
		}

		sinceAnchor := time.Duration(hr.EventTimestamp[0]-anchor.EventTimestamp[0]) * time.Second / 1024
		index := legAt(sessions, anchor.Timestamp.Add(sinceAnchor))
		if index < 0 {
			continue
		}

		hr.MarkAsExpandedField(hrEventTimestampFieldNum, false)
		hr.EventTimestamp12 = nil

		if len(legs[index]) == 0 && !isAnchor {
			legs[index] = append(legs[index], anchor)
		}
		legs[index] = append(legs[index], hr)
	}

	return legs
}
