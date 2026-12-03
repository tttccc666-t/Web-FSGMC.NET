<?php
declare(strict_types=1);

/**
 * 纯 PHP Minecraft Java 版服务器状态查询（Server List Ping 1.7+ 协议）
 * 支持自动解析 _minecraft._tcp.<host> SRV 记录、延迟测量、MOTD 解析与文件缓存。
 */
final class MinecraftPing
{
    /**
     * 带本地缓存地获取服务器状态
     *
     * @return array<string, mixed>
     */
    public static function queryCached(
        string $host,
        int $port,
        bool $useSrv,
        float $timeout,
        string $cachePath,
        int $ttl = 30
    ): array {
        $now = time();
        if (is_file($cachePath)) {
            $raw = @file_get_contents($cachePath);
            if ($raw !== false) {
                $cached = json_decode($raw, true);
                if (is_array($cached) && isset($cached['checked_at']) && ($now - (int) $cached['checked_at']) < $ttl) {
                    $cached['cached'] = true;
                    return $cached;
                }
            }
        }

        $result = self::query($host, $port, $useSrv, $timeout);
        $result['checked_at'] = $now;
        $result['cached'] = false;

        $dir = dirname($cachePath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        @file_put_contents($cachePath, json_encode($result, JSON_UNESCAPED_UNICODE), LOCK_EX);

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    public static function query(string $host, int $port = 25565, bool $useSrv = true, float $timeout = 2.5): array
    {
        $connectHost = $host;
        $connectPort = $port;

        if ($useSrv && function_exists('dns_get_record')) {
            $srv = @dns_get_record('_minecraft._tcp.' . $host, DNS_SRV);
            if (is_array($srv) && !empty($srv[0]['target']) && !empty($srv[0]['port'])) {
                $connectHost = rtrim((string) $srv[0]['target'], '.');
                $connectPort = (int) $srv[0]['port'];
            }
        }

        $start = microtime(true);
        $errno = 0;
        $errstr = '';
        $socket = @fsockopen($connectHost, $connectPort, $errno, $errstr, $timeout);

        if (!$socket) {
            return [
                'online'  => false,
                'address' => $host,
                'players' => ['online' => 0, 'max' => 0, 'sample' => []],
                'version' => null,
                'motd'    => '服务器维护或暂不可达',
                'latency' => null,
                'favicon' => null,
            ];
        }

        stream_set_timeout($socket, (int) ceil($timeout), (int) (($timeout - floor($timeout)) * 1_000_000));

        try {
            // 1. Handshake packet (Packet ID 0x00, Next State = 1 for Status)
            $handshakeData = self::packVarInt(0x00)
                . self::packVarInt(767) // 1.21+ protocol
                . self::packVarInt(strlen($host)) . $host
                . pack('n', $connectPort)
                . self::packVarInt(1);

            fwrite($socket, self::packVarInt(strlen($handshakeData)) . $handshakeData);

            // 2. Status Request packet (Packet ID 0x00)
            fwrite($socket, "\x01\x00");

            // 3. Read Status Response
            $packetLen = self::readVarInt($socket);
            if ($packetLen < 1) {
                throw new RuntimeException('Empty SLP response.');
            }
            $packetId = self::readVarInt($socket);
            if ($packetId !== 0x00) {
                throw new RuntimeException("Unexpected SLP packet ID: {$packetId}");
            }
            $jsonLen = self::readVarInt($socket);
            $jsonStr = self::readExact($socket, $jsonLen);
            $latency = (int) round((microtime(true) - $start) * 1000);

            $payload = json_decode($jsonStr, true);
            if (!is_array($payload)) {
                throw new RuntimeException('Invalid SLP JSON payload.');
            }

            $sample = [];
            if (isset($payload['players']['sample']) && is_array($payload['players']['sample'])) {
                foreach (array_slice($payload['players']['sample'], 0, 8) as $p) {
                    if (is_array($p) && !empty($p['name'])) {
                        $sample[] = [
                            'name' => self::stripFormatting((string) $p['name']),
                            'id'   => (string) ($p['id'] ?? ''),
                        ];
                    }
                }
            }

            return [
                'online'  => true,
                'address' => $host,
                'players' => [
                    'online' => (int) ($payload['players']['online'] ?? 0),
                    'max'    => (int) ($payload['players']['max'] ?? 0),
                    'sample' => $sample,
                ],
                'version' => self::stripFormatting((string) ($payload['version']['name'] ?? '1.21+')),
                'motd'    => self::extractMotd($payload['description'] ?? ''),
                'latency' => $latency,
                'favicon' => isset($payload['favicon']) && is_string($payload['favicon']) ? $payload['favicon'] : null,
            ];
        } catch (Throwable) {
            return [
                'online'  => false,
                'address' => $host,
                'players' => ['online' => 0, 'max' => 0, 'sample' => []],
                'version' => null,
                'motd'    => '状态同步中，请稍候刷新',
                'latency' => null,
                'favicon' => null,
            ];
        } finally {
            fclose($socket);
        }
    }

    private static function packVarInt(int $value): string
    {
        $out = '';
        while (true) {
            if (($value & ~0x7F) === 0) {
                $out .= chr($value);
                return $out;
            }
            $out .= chr(($value & 0x7F) | 0x80);
            $value = ($value >> 7) & 0x01FFFFFF;
        }
    }

    /**
     * @param resource $socket
     */
    private static function readVarInt($socket): int
    {
        $value = 0;
        $position = 0;
        while (true) {
            $byte = fread($socket, 1);
            if ($byte === false || $byte === '') {
                throw new RuntimeException('Socket EOF while reading VarInt.');
            }
            $b = ord($byte);
            $value |= ($b & 0x7F) << $position;
            if (($b & 0x80) === 0) {
                return $value;
            }
            $position += 7;
            if ($position >= 32) {
                throw new RuntimeException('VarInt too large.');
            }
        }
    }

    /**
     * @param resource $socket
     */
    private static function readExact($socket, int $length): string
    {
        $buf = '';
        while (strlen($buf) < $length) {
            $chunk = fread($socket, $length - strlen($buf));
            if ($chunk === false || $chunk === '') {
                break;
            }
            $buf .= $chunk;
        }
        return $buf;
    }

    /**
     * @param mixed $desc
     */
    private static function extractMotd($desc): string
    {
        if (is_string($desc)) {
            return trim(self::stripFormatting($desc));
        }
        if (is_array($desc)) {
            $text = (string) ($desc['text'] ?? '');
            if (isset($desc['extra']) && is_array($desc['extra'])) {
                foreach ($desc['extra'] as $part) {
                    $text .= self::extractMotd($part);
                }
            }
            return trim(preg_replace('/\s+/', ' ', self::stripFormatting($text)) ?? '');
        }
        return '';
    }

    private static function stripFormatting(string $str): string
    {
        return preg_replace('/§[0-9a-fk-orx]/iu', '', $str) ?? $str;
    }
}
