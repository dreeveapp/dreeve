<?php

declare(strict_types=1);

namespace App\Domain\Settings;

use App\Infrastructure\Config\Leaflet\HeatmapConfig;
use App\Infrastructure\Config\Leaflet\LeafletConfig;
use App\Infrastructure\Serialization\Input;

final readonly class MapsSettings
{
    public const string DEFAULT_POLYLINE_COLOR = '#fc6719';
    public const string DEFAULT_TILE_LAYER_URL = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';
    public const int DEFAULT_HEATMAP_INITIAL_ZOOM = 12;

    private function __construct(
        private LeafletConfig $leafletConfig,
        private HeatmapConfig $heatmapConfig,
    ) {
    }

    /**
     * @param array<string, mixed>|null $data
     */
    public static function fromArray(?array $data): self
    {
        $input = Input::from($data ?? []);
        $heatmap = $input->input('heatmap') ?? Input::from([]);
        $initialCenter = Input::from(array_values($heatmap->array('initialCenter') ?? []));

        $polylineColor = $input->string('polylineColor') ?? self::DEFAULT_POLYLINE_COLOR;
        $tileLayerUrls = array_values(array_filter($input->array('tileLayerUrl') ?? [])) ?: [self::DEFAULT_TILE_LAYER_URL];
        $enableGreyScale = $input->bool('enableGreyScale') ?? true;
        $requireCtrlToZoom = $input->bool('requireCtrlToZoom') ?? true;

        $leafletConfig = LeafletConfig::create(
            polylineColor: $polylineColor,
            tileLayerUrls: $tileLayerUrls,
            enableGreyScale: $enableGreyScale,
            requireCtrlToZoom: $requireCtrlToZoom,
        );

        $heatmapLeafletConfig = $leafletConfig;
        $heatmapStyle = $heatmap->input('style');
        if ($heatmapStyle?->bool('enabled')) {
            $heatmapLeafletConfig = LeafletConfig::create(
                polylineColor: $heatmapStyle->string('polylineColor') ?? $polylineColor,
                tileLayerUrls: array_values(array_filter($heatmapStyle->array('tileLayerUrl') ?? [])) ?: $tileLayerUrls,
                enableGreyScale: $heatmapStyle->bool('enableGreyScale') ?? $enableGreyScale,
                requireCtrlToZoom: $requireCtrlToZoom,
            );
        }

        return new self(
            leafletConfig: $leafletConfig,
            heatmapConfig: HeatmapConfig::create(
                leafletConfig: $heatmapLeafletConfig,
                initialCenterLatitude: $initialCenter->string('0') ?? (string) $initialCenter->float('0'),
                initialCenterLongitude: $initialCenter->string('1') ?? (string) $initialCenter->float('1'),
                initialZoom: $heatmap->string('initialZoom') ?? (string) ($heatmap->float('initialZoom') ?? self::DEFAULT_HEATMAP_INITIAL_ZOOM),
            ),
        );
    }

    public function getLeafletConfig(): LeafletConfig
    {
        return $this->leafletConfig;
    }

    public function getHeatmapConfig(): HeatmapConfig
    {
        return $this->heatmapConfig;
    }
}
