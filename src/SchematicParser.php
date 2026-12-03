<?php
declare(strict_types=1);

/**
 * 纯 PHP Sponge Schematic (.schem v2 / v3) 二进制 NBT 解析器
 * 直接读取服务器初始空岛 .schem 文件，提取方块坐标、状态与方块实体，并输出轻量化 JSON 供前端 Three.js 渲染。
 */
final class SchematicParser
{
    private string $data = '';
    private int $pos = 0;
    private int $len = 0;

    /**
     * 解析指定 .schem 文件（带基于 mtime 的本地缓存）
     *
     * @return array<string, mixed>
     */
    public static function loadCached(string $schemPath, string $cachePath): array
    {
        if (!is_file($schemPath)) {
            throw new RuntimeException("Schematic file not found: {$schemPath}");
        }

        $mtime = (int) filemtime($schemPath);
        if (is_file($cachePath)) {
            $rawCache = @file_get_contents($cachePath);
            if ($rawCache !== false) {
                $decoded = json_decode($rawCache, true);
                if (is_array($decoded) && ($decoded['source_mtime'] ?? null) === $mtime) {
                    return $decoded;
                }
            }
        }

        $parser = new self();
        $result = $parser->parseFile($schemPath);
        $result['source_mtime'] = $mtime;

        $cacheDir = dirname($cachePath);
        if (!is_dir($cacheDir)) {
            @mkdir($cacheDir, 0755, true);
        }
        @file_put_contents($cachePath, json_encode($result, JSON_UNESCAPED_UNICODE), LOCK_EX);

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    public function parseFile(string $path): array
    {
        $compressed = file_get_contents($path);
        if ($compressed === false) {
            throw new RuntimeException("Unable to read schematic: {$path}");
        }

        // GZip 解压（兼容未压缩 NBT）
        if (strlen($compressed) >= 2 && ord($compressed[0]) === 0x1F && ord($compressed[1]) === 0x8B) {
            $uncompressed = @gzdecode($compressed);
            if ($uncompressed === false) {
                throw new RuntimeException('Failed to decompress GZip schematic data.');
            }
            $this->data = $uncompressed;
        } else {
            $this->data = $compressed;
        }

        $this->pos = 0;
        $this->len = strlen($this->data);

        $rootType = $this->readByteUnsigned();
        if ($rootType !== 10) {
            throw new RuntimeException("Invalid NBT root tag: {$rootType}");
        }
        $this->readString(); // root name
        $root = $this->readCompound();

        // Sponge Schematic v3 将内容包裹在 "Schematic" 复合标签中；v2 直接在根标签
        $schem = isset($root['Schematic']) && is_array($root['Schematic']) ? $root['Schematic'] : $root;

        $width   = (int) ($schem['Width'] ?? 0);
        $height  = (int) ($schem['Height'] ?? 0);
        $length  = (int) ($schem['Length'] ?? 0);
        $version = (int) ($schem['Version'] ?? 2);

        if (isset($schem['Blocks']) && is_array($schem['Blocks'])) {
            // Sponge v3
            $paletteMap = $schem['Blocks']['Palette'] ?? [];
            $blockBytes = $schem['Blocks']['Data'] ?? '';
            $blockEntities = $schem['Blocks']['BlockEntities'] ?? [];
        } else {
            // Sponge v2
            $paletteMap = $schem['Palette'] ?? [];
            $blockBytes = $schem['BlockData'] ?? '';
            $blockEntities = $schem['BlockEntities'] ?? [];
        }

        /** @var array<int, string> $idToState */
        $idToState = [];
        foreach ($paletteMap as $stateName => $id) {
            $idToState[(int) $id] = (string) $stateName;
        }

        // 解码 VarInt 方块索引数组
        $indices = $this->decodeVarInts((string) $blockBytes);
        $expected = $width * $height * $length;

        $rawBlocks = [];
        $minX = PHP_INT_MAX; $maxX = PHP_INT_MIN;
        $minY = PHP_INT_MAX; $maxY = PHP_INT_MIN;
        $minZ = PHP_INT_MAX; $maxZ = PHP_INT_MIN;

        $idx = 0;
        for ($y = 0; $y < $height; $y++) {
            for ($z = 0; $z < $length; $z++) {
                for ($x = 0; $x < $width; $x++) {
                    if ($idx >= count($indices)) {
                        break 3;
                    }
                    $paletteId = $indices[$idx++];
                    $state = $idToState[$paletteId] ?? 'minecraft:air';
                    if ($state === 'minecraft:air' || $state === 'minecraft:cave_air' || $state === 'minecraft:void_air') {
                        continue;
                    }
                    $rawBlocks[] = [$x, $y, $z, $state];
                    if ($x < $minX) $minX = $x;
                    if ($x > $maxX) $maxX = $x;
                    if ($y < $minY) $minY = $y;
                    if ($y > $maxY) $maxY = $y;
                    if ($z < $minZ) $minZ = $z;
                    if ($z > $maxZ) $maxZ = $z;
                }
            }
        }

        // 计算草坪表层高度作为基准 y=0，并将水平中心对齐到 (0, 0)
        $grassYCounts = [];
        foreach ($rawBlocks as $b) {
            if (str_starts_with($b[3], 'minecraft:grass_block')) {
                $grassYCounts[$b[1]] = ($grassYCounts[$b[1]] ?? 0) + 1;
            }
        }
        arsort($grassYCounts);
        $surfaceY = !empty($grassYCounts) ? (int) array_key_first($grassYCounts) : ($minY !== PHP_INT_MAX ? $minY : 0);

        $centerX = $minX !== PHP_INT_MAX ? (int) round(($minX + $maxX) / 2) : 0;
        $centerZ = $minZ !== PHP_INT_MAX ? (int) round(($minZ + $maxZ) / 2) : 0;

        // 压缩调色板：只保留实际用到的非空气方块状态
        $compactPalette = [];
        $stateToCompact = [];
        $blocks = [];

        foreach ($rawBlocks as [$x, $y, $z, $state]) {
            if (!isset($stateToCompact[$state])) {
                $stateToCompact[$state] = count($compactPalette);
                $compactPalette[] = $state;
            }
            $blocks[] = [
                $x - $centerX,
                $y - $surfaceY,
                $z - $centerZ,
                $stateToCompact[$state],
            ];
        }

        // 提取告示牌文字（彩蛋元数据）
        $signLines = [];
        if (is_array($blockEntities)) {
            foreach ($blockEntities as $be) {
                if (!is_array($be)) continue;
                $id = (string) ($be['Id'] ?? ($be['Data']['id'] ?? ''));
                if (str_contains($id, 'sign')) {
                    $messages = $be['Data']['front_text']['messages'] ?? [];
                    if (is_array($messages)) {
                        foreach ($messages as $m) {
                            if (is_string($m)) {
                                $signLines[] = $m;
                            } elseif (is_array($m)) {
                                $line = (string) ($m['text'] ?? ($m[''] ?? ''));
                                if (isset($m['extra']) && is_array($m['extra'])) {
                                    foreach ($m['extra'] as $ex) {
                                        if (is_array($ex) && isset($ex['text'])) {
                                            $line .= (string) $ex['text'];
                                        }
                                    }
                                }
                                if ($line !== '') {
                                    $signLines[] = $line;
                                }
                            }
                        }
                    }
                }
            }
        }

        return [
            'format'      => "sponge-v{$version}",
            'source_file' => basename($path),
            'dimensions'  => ['width' => $width, 'height' => $height, 'length' => $length, 'expected' => $expected],
            'bounds'      => [
                'minX' => $minX - $centerX,
                'maxX' => $maxX - $centerX,
                'minY' => $minY - $surfaceY,
                'maxY' => $maxY - $surfaceY,
                'minZ' => $minZ - $centerZ,
                'maxZ' => $maxZ - $centerZ,
            ],
            'block_count' => count($blocks),
            'palette'     => $compactPalette,
            'blocks'      => $blocks,
            'sign_lines'  => $signLines,
        ];
    }

    /**
     * @return array<int, int>
     */
    private function decodeVarInts(string $raw): array
    {
        $result = [];
        $len = strlen($raw);
        $i = 0;
        while ($i < $len) {
            $value = 0;
            $shift = 0;
            while ($i < $len) {
                $byte = ord($raw[$i++]);
                $value |= ($byte & 0x7F) << $shift;
                if (($byte & 0x80) === 0) {
                    break;
                }
                $shift += 7;
            }
            $result[] = $value;
        }
        return $result;
    }

    private function readBytes(int $n): string
    {
        if ($this->pos + $n > $this->len) {
            throw new RuntimeException('Unexpected EOF while reading NBT.');
        }
        $slice = substr($this->data, $this->pos, $n);
        $this->pos += $n;
        return $slice;
    }

    private function readByteUnsigned(): int
    {
        return ord($this->readBytes(1));
    }

    private function readByteSigned(): int
    {
        $v = unpack('c', $this->readBytes(1));
        return (int) $v[1];
    }

    private function readShort(): int
    {
        $v = unpack('n', $this->readBytes(2));
        $val = (int) $v[1];
        return $val >= 0x8000 ? $val - 0x10000 : $val;
    }

    private function readInt(): int
    {
        $v = unpack('N', $this->readBytes(4));
        $val = (int) $v[1];
        return $val >= 0x80000000 ? $val - 0x100000000 : $val;
    }

    private function readLong(): int
    {
        $v = unpack('J', $this->readBytes(8));
        return (int) $v[1];
    }

    private function readFloat(): float
    {
        $v = unpack('G', $this->readBytes(4));
        return (float) $v[1];
    }

    private function readDouble(): float
    {
        $v = unpack('E', $this->readBytes(8));
        return (float) $v[1];
    }

    private function readString(): string
    {
        $len = unpack('n', $this->readBytes(2))[1];
        return $len > 0 ? $this->readBytes((int) $len) : '';
    }

    /**
     * @return mixed
     */
    private function readTag(int $type)
    {
        return match ($type) {
            1  => $this->readByteSigned(),
            2  => $this->readShort(),
            3  => $this->readInt(),
            4  => $this->readLong(),
            5  => $this->readFloat(),
            6  => $this->readDouble(),
            7  => $this->readBytes(max(0, $this->readInt())), // Byte Array (raw string)
            8  => $this->readString(),
            9  => $this->readList(),
            10 => $this->readCompound(),
            11 => $this->readIntArray(),
            12 => $this->readLongArray(),
            default => throw new RuntimeException("Unknown NBT tag type: {$type}"),
        };
    }

    /**
     * @return array<int, mixed>
     */
    private function readList(): array
    {
        $elemType = $this->readByteUnsigned();
        $count = $this->readInt();
        $list = [];
        for ($i = 0; $i < $count; $i++) {
            $list[] = $this->readTag($elemType);
        }
        return $list;
    }

    /**
     * @return array<string, mixed>
     */
    private function readCompound(): array
    {
        $map = [];
        while (true) {
            $type = $this->readByteUnsigned();
            if ($type === 0) {
                break;
            }
            $name = $this->readString();
            $map[$name] = $this->readTag($type);
        }
        return $map;
    }

    /**
     * @return array<int, int>
     */
    private function readIntArray(): array
    {
        $count = $this->readInt();
        $arr = [];
        for ($i = 0; $i < $count; $i++) {
            $arr[] = $this->readInt();
        }
        return $arr;
    }

    /**
     * @return array<int, int>
     */
    private function readLongArray(): array
    {
        $count = $this->readInt();
        $arr = [];
        for ($i = 0; $i < $count; $i++) {
            $arr[] = $this->readLong();
        }
        return $arr;
    }
}
