// Command fit-tool decodes a Garmin .FIT file read from stdin and writes its
// contents to stdout as JSON. It is a thin wrapper around github.com/muktihari/fit so the
// PHP application can decode FIT files through a Symfony Process call.
//
// Usage:
//
//	fit-tool < activity.fit
//	fit-tool split < activity.fit
//
// Output shape of the decode, one JSON object per FIT message, one message per line:
//
//	{"name":"record","fields":{"position_lat":533590487,"speed":4.123}}
//
// Field values already have their FIT scale/offset applied. Invalid/unset
// fields (the FIT "no value" sentinel, or a non-finite float) are left out of
// "fields"; inside array values they are emitted as null so every line is
// valid JSON. When a message holds the same field name twice,
// the last value wins. A single .FIT file may contain several chained FIT
// files; their messages are written one after another.
//
// The split mode turns a multi-sport file into one FIT file per leg, leaving
// transitions out. It writes one JSON object per leg, one per line:
//
//	{"sport":"cycling","fit":"<base64 FIT file>"}
//
// It prints nothing for a file that holds only one sport.
//
// On success it prints the output and exits 0. On any error it prints a
// message to stderr and exits non-zero.
package main

import (
	"fmt"
	"os"
)

func main() {
	var err error
	switch {
	case len(os.Args) == 1:
		err = runDecode(os.Stdin)
	case len(os.Args) == 2 && os.Args[1] == "split":
		err = runSplit(os.Stdin)
	default:
		fmt.Fprintln(os.Stderr, "usage: fit-tool [split] < activity.fit")
		os.Exit(2)
	}

	if err != nil {
		fmt.Fprintf(os.Stderr, "fit-tool: %v\n", err)
		os.Exit(1)
	}
}
