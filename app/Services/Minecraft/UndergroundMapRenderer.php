<?php

namespace App\Services\Minecraft;

use RuntimeException;
use InvalidArgumentException;
use Exception;

class UndergroundMapRenderer
{
    public function __construct(
        private readonly RegionReader $regions,
        private readonly ChunkReader $chunks,
        private readonly BlockStateReader $blocks,
        private readonly UndergroundBlockRegistry $registry,
    ) {}

    public function render(string $regionPath, string $outputPath, int $y): array
    {
        if ($y < -64 || $y > 319) {
            throw new InvalidArgumentException('Y muss zwischen -64 und 319 liegen.');
        }
        if (!preg_match('/^r\.(-?\d+)\.(-?\d+)\.mca$/D', basename($regionPath), $m)) {
            throw new InvalidArgumentException('Ungültiger Regionsdateiname.');
        }
        $start = microtime(true);
        $rx = (int) $m[1];
        $rz = (int) $m[2];
        $region = $this->regions->read($regionPath);
        $rows = array_fill(0, 512, str_repeat("\xff", 1024));
        $palette = $indices = $counts = $errors = [];
        $rendered = $skipped = 0;
        foreach ($region['chunks'] as $entry) {
            try {
                $chunk = $this->chunks->read($regionPath, $entry);
                $status = $chunk['nbt']['data']['Status'] ?? $chunk['nbt']['data']['status'] ?? null;
                if (!in_array($status, ['full', 'minecraft:full'], true)) {
                    $skipped++;
                    continue;
                }
                $cx = $chunk['chunk_x'] - $rx * 32;
                $cz = $chunk['chunk_z'] - $rz * 32;
                if ($cx < 0 || $cx > 31 || $cz < 0 || $cz > 31) {
                    throw new RuntimeException('Chunk außerhalb der Region.');
                }
                $sections = $this->blocks->getSections($chunk);
                $sy = (int) floor($y / 16);
                // Fehlende Sektionen konservativ als unbekannt behandeln.
                if (!isset($sections[$sy])) {
                    $skipped++;
                    continue;
                }
                $tile = [];
                $tileCounts = [];
                for ($z = 0; $z < 16; $z++) {
                    $row = '';
                    for ($x = 0; $x < 16; $x++) {
                        $id = $this->blocks->getBlock($sections, $x, $y, $z);
                        if (!is_string($id) || $id === '') {
                            throw new RuntimeException('Ungültige Block-ID.');
                        }
                        if (!isset($indices[$id])) {
                            $index = count($palette);
                            if ($index >= 65535) {
                                throw new RuntimeException('Blockpalette voll.');
                            }
                            $palette[] = $this->registry->get($id);
                            $indices[$id] = $index;
                        }
                        $row .= pack('v', $indices[$id]);
                        $tileCounts[$id] = ($tileCounts[$id] ?? 0) + 1;
                    }
                    $tile[] = $row;
                }
                foreach ($tile as $z => $row) {
                    $i = $cz * 16 + $z;
                    $rows[$i] = substr_replace($rows[$i], $row, $cx * 32, 32);
                }
                foreach ($tileCounts as $id => $count) {
                    $counts[$id] = ($counts[$id] ?? 0) + $count;
                }
                $rendered++;
            } catch (Exception $e) {
                $errors[] = ['chunk_x' => $entry['chunk_x'] ?? null, 'chunk_z' => $entry['chunk_z'] ?? null, 'message' => $e->getMessage()];
            }
        }
        $binary = implode('', $rows);
        $gzip = gzencode($binary, 6);
        if ($gzip === false) {
            throw new RuntimeException('GZIP-Komprimierung fehlgeschlagen.');
        }
        $dir = dirname($outputPath);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('Ausgabeverzeichnis konnte nicht erstellt werden.');
        }
        if (file_put_contents($outputPath, $gzip, LOCK_EX) !== strlen($gzip)) {
            throw new RuntimeException('Binärdatei konnte nicht vollständig geschrieben werden.');
        }
        arsort($counts);
        return [
            'format_version' => 1, 'region' => basename($regionPath),
            'region_x' => $rx, 'region_z' => $rz, 'y' => $y,
            'width' => 512, 'height' => 512, 'bytes_per_block' => 2,
            'byte_order' => 'little_endian', 'missing_block' => 65535,
            'stored_chunks' => count($region['chunks']), 'rendered_chunks' => $rendered,
            'skipped_chunks' => $skipped, 'rendered_pixels' => $rendered * 256,
            'missing_pixels' => 262144 - $rendered * 256,
            'unique_blocks' => count($counts), 'block_counts' => $counts, 'palette' => $palette,
            'raw_bytes' => strlen($binary), 'compressed_bytes' => strlen($gzip),
            'compression_savings_percent' => round(100 * (1 - strlen($gzip) / strlen($binary)), 2),
            'output_path' => $outputPath, 'error_count' => count($errors), 'errors' => $errors,
            'render_time' => round(microtime(true) - $start, 3),
        ];
    }
}
