<?php
/**
 * Unlock password-protected credit card statement PDFs for extraction.
 * Password is used only in memory and is never logged or stored.
 */

function ccPdfPadPassword(string $password): string
{
    $pad = hex2bin('28BF4E5E4E758A4164004E56FFFA01082E2E00B6D0683E802F0CA9FE6453697A');
    $password = substr($password, 0, 32);
    return $password . substr($pad, 0, 32 - strlen($password));
}

function ccPdfRc4(string $key, string $data): string
{
    $s = range(0, 255);
    $j = 0;
    $keyLen = max(1, strlen($key));
    for ($i = 0; $i < 256; $i++) {
        $j = ($j + $s[$i] + ord($key[$i % $keyLen])) & 255;
        $tmp = $s[$i];
        $s[$i] = $s[$j];
        $s[$j] = $tmp;
    }
    $i = 0;
    $j = 0;
    $out = '';
    $len = strlen($data);
    for ($k = 0; $k < $len; $k++) {
        $i = ($i + 1) & 255;
        $j = ($j + $s[$i]) & 255;
        $tmp = $s[$i];
        $s[$i] = $s[$j];
        $s[$j] = $tmp;
        $out .= $data[$k] ^ chr($s[($s[$i] + $s[$j]) & 255]);
    }
    return $out;
}

function ccPdfXorKey(string $key, int $value): string
{
    $out = '';
    $len = strlen($key);
    for ($i = 0; $i < $len; $i++) {
        $out .= chr(ord($key[$i]) ^ $value);
    }
    return $out;
}

function ccPdfMd5(string $data): string
{
    return md5($data, true);
}

function ccPdfComputeKeyR4(string $password, string $owner, int $permissions, string $fileId, int $revision, int $keyLen, bool $encryptMetadata): string
{
    $hash = ccPdfMd5(ccPdfPadPassword($password) . $owner . pack('V', $permissions) . $fileId . (($revision >= 4 && !$encryptMetadata) ? "\xFF\xFF\xFF\xFF" : ''));
    if ($revision >= 3) {
        for ($i = 0; $i < 50; $i++) {
            $hash = ccPdfMd5(substr($hash, 0, $keyLen));
        }
    }
    return substr($hash, 0, $keyLen);
}

function ccPdfUserPasswordMatches(string $password, array $enc, string $fileId): ?string
{
    $revision = (int) $enc['R'];
    $keyLen = (int) $enc['key_len'];
    $key = ccPdfComputeKeyR4($password, $enc['O'], (int) $enc['P'], $fileId, $revision, $keyLen, !empty($enc['encrypt_metadata']));
    if ($revision <= 2) {
        $check = ccPdfRc4($key, ccPdfPadPassword(''));
        return hash_equals($enc['U'], $check) ? $key : null;
    }
    $hash = ccPdfMd5(ccPdfPadPassword('') . $fileId);
    $check = ccPdfRc4($key, $hash);
    for ($i = 1; $i <= 19; $i++) {
        $check = ccPdfRc4(ccPdfXorKey($key, $i), $check);
    }
    return hash_equals(substr($enc['U'], 0, 16), substr($check, 0, 16)) ? $key : null;
}

function ccPdfOwnerPasswordToUser(string $password, array $enc): string
{
    $revision = (int) $enc['R'];
    $keyLen = (int) $enc['key_len'];
    $hash = ccPdfMd5(ccPdfPadPassword($password));
    if ($revision >= 3) {
        for ($i = 0; $i < 50; $i++) {
            $hash = ccPdfMd5($hash);
        }
    }
    $rc4Key = substr($hash, 0, $revision <= 2 ? 5 : $keyLen);
    $value = $enc['O'];
    if ($revision <= 2) {
        return ccPdfRc4($rc4Key, $value);
    }
    for ($i = 19; $i >= 0; $i--) {
        $value = ccPdfRc4(ccPdfXorKey($rc4Key, $i), $value);
    }
    return $value;
}

function ccPdfAesCbcDecrypt(string $key, string $data, bool $withPadding = true): ?string
{
    if (strlen($data) < 16) {
        return null;
    }
    $iv = substr($data, 0, 16);
    $cipher = substr($data, 16);
    if ($cipher === '' || (strlen($cipher) % 16) !== 0) {
        return null;
    }
    $algo = strlen($key) === 32 ? 'aes-256-cbc' : 'aes-128-cbc';
    $flags = OPENSSL_RAW_DATA | ($withPadding ? 0 : OPENSSL_ZERO_PADDING);
    $plain = openssl_decrypt($cipher, $algo, $key, $flags, $iv);
    return $plain === false ? null : $plain;
}

function ccPdfHashR6(int $revision, string $password, string $salt, string $udata): string
{
    $k = hash('sha256', $password . $salt . $udata, true);
    if ($revision < 6) {
        return $k;
    }
    $count = 0;
    while (true) {
        $count++;
        $k1 = $password . $k . $udata;
        $block = str_repeat($k1, 64);
        if ((strlen($block) % 16) !== 0) {
            $block .= str_repeat("\0", 16 - (strlen($block) % 16));
        }
        $e = openssl_encrypt($block, 'aes-128-cbc', substr($k, 0, 16), OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING, substr($k, 16, 16));
        if ($e === false) {
            return $k;
        }
        $mod = 0;
        for ($i = 0; $i < 16; $i++) {
            $mod += ord($e[$i]);
        }
        $algo = ['sha256', 'sha384', 'sha512'][$mod % 3];
        $k = hash($algo, $e, true);
        if ($count >= 64 && ord($e[strlen($e) - 1]) <= ($count - 32)) {
            break;
        }
    }
    return substr($k, 0, 32);
}

function ccPdfComputeKeyR6(string $password, array $enc): ?string
{
    $password = substr($password, 0, 127);
    $revision = (int) $enc['R'];
    $u = $enc['U'];
    $o = $enc['O'];
    $iv = str_repeat("\0", 16);
    if (strlen($u) >= 48 && strlen($enc['UE']) >= 32) {
        $check = ccPdfHashR6($revision, $password, substr($u, 32, 8), '');
        if (hash_equals(substr($u, 0, 32), $check)) {
            $tmp = ccPdfHashR6($revision, $password, substr($u, 40, 8), '');
            $key = openssl_decrypt($enc['UE'], 'aes-256-cbc', $tmp, OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING, $iv);
            if ($key !== false && strlen($key) >= 32) {
                return substr($key, 0, 32);
            }
        }
    }
    if (strlen($o) >= 48 && strlen($enc['OE']) >= 32 && strlen($u) >= 48) {
        $check = ccPdfHashR6($revision, $password, substr($o, 32, 8), substr($u, 0, 48));
        if (hash_equals(substr($o, 0, 32), $check)) {
            $tmp = ccPdfHashR6($revision, $password, substr($o, 40, 8), substr($u, 0, 48));
            $key = openssl_decrypt($enc['OE'], 'aes-256-cbc', $tmp, OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING, $iv);
            if ($key !== false && strlen($key) >= 32) {
                return substr($key, 0, 32);
            }
        }
    }
    return null;
}

function ccPdfObjectKey(string $fileKey, int $obj, int $gen, bool $aes, int $keyLen): string
{
    if (strlen($fileKey) === 32 && $aes) {
        return $fileKey;
    }
    $data = $fileKey . pack('V', $obj);
    $data = substr($data, 0, strlen($fileKey) + 3) . pack('v', $gen);
    if ($aes) {
        $data .= 'sAlT';
    }
    return substr(ccPdfMd5($data), 0, min($keyLen + 5, 16));
}

function ccPdfDecryptBytes(string $data, string $fileKey, int $obj, int $gen, string $method, int $keyLen): ?string
{
    if ($method === 'identity' || $data === '') {
        return $data;
    }
    $aes = ($method === 'aes' || $method === 'aes256');
    $key = $method === 'aes256' ? $fileKey : ccPdfObjectKey($fileKey, $obj, $gen, $aes, $keyLen);
    if ($method === 'rc4') {
        return ccPdfRc4($key, $data);
    }
    return ccPdfAesCbcDecrypt($key, $data, true);
}

function ccPdfSkipWs(string $data, int &$pos): void
{
    $len = strlen($data);
    while ($pos < $len) {
        $c = $data[$pos];
        if ($c === "\0" || $c === "\t" || $c === "\n" || $c === "\f" || $c === "\r" || $c === ' ') {
            $pos++;
            continue;
        }
        if ($c === '%') {
            while ($pos < $len && $data[$pos] !== "\n" && $data[$pos] !== "\r") {
                $pos++;
            }
            continue;
        }
        break;
    }
}

function ccPdfReadLiteral(string $data, int &$pos): string
{
    $len = strlen($data);
    $pos++;
    $out = '';
    $depth = 1;
    while ($pos < $len && $depth > 0) {
        $c = $data[$pos++];
        if ($c === '\\') {
            if ($pos >= $len) {
                break;
            }
            $n = $data[$pos++];
            $map = ['n' => "\n", 'r' => "\r", 't' => "\t", 'b' => "\x08", 'f' => "\x0C", '(' => '(', ')' => ')', '\\' => '\\'];
            if (isset($map[$n])) {
                $out .= $map[$n];
            } elseif ($n >= '0' && $n <= '7') {
                $oct = $n;
                for ($i = 0; $i < 2 && $pos < $len && $data[$pos] >= '0' && $data[$pos] <= '7'; $i++) {
                    $oct .= $data[$pos++];
                }
                $out .= chr(octdec($oct) & 255);
            } elseif ($n === "\r") {
                if ($pos < $len && $data[$pos] === "\n") {
                    $pos++;
                }
            } elseif ($n !== "\n") {
                $out .= $n;
            }
            continue;
        }
        if ($c === '(') {
            $depth++;
            $out .= $c;
            continue;
        }
        if ($c === ')') {
            $depth--;
            if ($depth === 0) {
                break;
            }
            $out .= $c;
            continue;
        }
        $out .= $c;
    }
    return $out;
}

function ccPdfReadHex(string $data, int &$pos): string
{
    $len = strlen($data);
    $pos++;
    $hex = '';
    while ($pos < $len && $data[$pos] !== '>') {
        $c = $data[$pos++];
        if (ctype_xdigit($c)) {
            $hex .= $c;
        }
    }
    if ($pos < $len && $data[$pos] === '>') {
        $pos++;
    }
    if ((strlen($hex) % 2) === 1) {
        $hex .= '0';
    }
    return $hex === '' ? '' : (hex2bin($hex) ?: '');
}

function ccPdfFindKeyword(string $data, int $pos, string $word): int
{
    $len = strlen($data);
    $wlen = strlen($word);
    while ($pos < $len) {
        ccPdfSkipWs($data, $pos);
        if ($pos >= $len) {
            break;
        }
        $c = $data[$pos];
        if ($c === '(') {
            ccPdfReadLiteral($data, $pos);
            continue;
        }
        if ($c === '<' && ($pos + 1 >= $len || $data[$pos + 1] !== '<')) {
            ccPdfReadHex($data, $pos);
            continue;
        }
        if ($c === '<' || $c === '>' || $c === '[' || $c === ']' || $c === '{' || $c === '}' || $c === '/') {
            if ($c === '/') {
                $pos++;
                while ($pos < $len && !ctype_space($data[$pos]) && strpos("()<>[]{}/%", $data[$pos]) === false) {
                    $pos++;
                }
                continue;
            }
            $pos += ($c === '<' || $c === '>') ? 2 : 1;
            continue;
        }
        if (substr($data, $pos, $wlen) === $word) {
            $after = $pos + $wlen;
            if ($after >= $len || ctype_space($data[$after]) || strpos("()<>[]{}/%", $data[$after]) !== false) {
                return $pos;
            }
        }
        $pos++;
    }
    return -1;
}

function ccPdfParseLength(string $dict, array $objects): int
{
    if (preg_match('/\/Length\s+(\d+)\s+(\d+)\s+R/', $dict, $m)) {
        $ref = (int) $m[1];
        if (!empty($objects[$ref]['body']) && preg_match('/^\s*(\d+)/', $objects[$ref]['body'], $n)) {
            return (int) $n[1];
        }
        return -1;
    }
    if (preg_match('/\/Length\s+(\d+)/', $dict, $m)) {
        return (int) $m[1];
    }
    return -1;
}

function ccPdfReadObjectAt(string $data, int $offset): ?array
{
    $pos = $offset;
    ccPdfSkipWs($data, $pos);
    if (!preg_match('/(\d+)\s+(\d+)\s+obj/', substr($data, $pos, 40), $m)) {
        return null;
    }
    $obj = (int) $m[1];
    $gen = (int) $m[2];
    $pos += strlen($m[0]);
    $bodyStart = $pos;
    $streamPos = ccPdfFindKeyword($data, $pos, 'stream');
    $endPos = ccPdfFindKeyword($data, $pos, 'endobj');
    if ($streamPos >= 0 && ($endPos < 0 || $streamPos < $endPos)) {
        $dict = substr($data, $bodyStart, $streamPos - $bodyStart);
        $pos = $streamPos + 6;
        if ($pos < strlen($data) && $data[$pos] === "\r") {
            $pos++;
        }
        if ($pos < strlen($data) && $data[$pos] === "\n") {
            $pos++;
        }
        return [
            'obj' => $obj,
            'gen' => $gen,
            'dict' => $dict,
            'stream_at' => $pos,
            'body' => $dict,
            'is_stream' => true,
        ];
    }
    if ($endPos < 0) {
        return null;
    }
    return [
        'obj' => $obj,
        'gen' => $gen,
        'dict' => substr($data, $bodyStart, $endPos - $bodyStart),
        'body' => substr($data, $bodyStart, $endPos - $bodyStart),
        'stream' => null,
        'is_stream' => false,
    ];
}

function ccPdfDecodeParms(string $dict): string
{
    if (preg_match('/\/DecodeParms\s*<<(.{0,500})>>/s', $dict, $m)) {
        return $m[1];
    }
    if (preg_match('/\/DP\s*<<(.{0,500})>>/s', $dict, $m)) {
        return $m[1];
    }
    return '';
}

function ccPdfApplyPredictor(string $data, string $dict): ?string
{
    $parms = ccPdfDecodeParms($dict);
    $source = $parms !== '' ? $parms : $dict;
    if (!preg_match('/\/Predictor\s+(\d+)/', $source, $m)) {
        return $data;
    }
    $predictor = (int) $m[1];
    if ($predictor <= 1) {
        return $data;
    }
    $colors = 1;
    $bits = 8;
    $columns = 1;
    if (preg_match('/\/Colors\s+(\d+)/', $source, $n)) {
        $colors = max(1, (int) $n[1]);
    }
    if (preg_match('/\/BitsPerComponent\s+(\d+)/', $source, $n)) {
        $bits = max(1, (int) $n[1]);
    }
    if (preg_match('/\/Columns\s+(\d+)/', $source, $n)) {
        $columns = max(1, (int) $n[1]);
    }
    $bpp = max(1, (int) ceil(($colors * $bits) / 8));
    $rowLen = (int) ceil(($columns * $colors * $bits) / 8);
    if ($rowLen < 1) {
        return null;
    }
    if ($predictor === 2) {
        if ($bits !== 8) {
            return null;
        }
        $out = '';
        $len = strlen($data);
        for ($i = 0; $i + $rowLen <= $len; $i += $rowLen) {
            $row = substr($data, $i, $rowLen);
            for ($c = $bpp; $c < $rowLen; $c++) {
                $row[$c] = chr((ord($row[$c]) + ord($row[$c - $bpp])) & 255);
            }
            $out .= $row;
        }
        return $out;
    }
    if ($predictor < 10 || $predictor > 15) {
        return null;
    }
    $out = '';
    $prev = str_repeat("\0", $rowLen);
    $pos = 0;
    $len = strlen($data);
    while ($pos < $len) {
        $filter = ord($data[$pos]);
        $pos++;
        $row = substr($data, $pos, $rowLen);
        if (strlen($row) < $rowLen) {
            return null;
        }
        $pos += $rowLen;
        $decoded = '';
        for ($i = 0; $i < $rowLen; $i++) {
            $raw = ord($row[$i]);
            $left = $i >= $bpp ? ord($decoded[$i - $bpp]) : 0;
            $up = ord($prev[$i]);
            $upLeft = $i >= $bpp ? ord($prev[$i - $bpp]) : 0;
            if ($filter === 0) {
                $val = $raw;
            } elseif ($filter === 1) {
                $val = ($raw + $left) & 255;
            } elseif ($filter === 2) {
                $val = ($raw + $up) & 255;
            } elseif ($filter === 3) {
                $val = ($raw + intdiv($left + $up, 2)) & 255;
            } elseif ($filter === 4) {
                $p = $left + $up - $upLeft;
                $pa = abs($p - $left);
                $pb = abs($p - $up);
                $pc = abs($p - $upLeft);
                $pred = ($pa <= $pb && $pa <= $pc) ? $left : (($pb <= $pc) ? $up : $upLeft);
                $val = ($raw + $pred) & 255;
            } else {
                return null;
            }
            $decoded .= chr($val);
        }
        $out .= $decoded;
        $prev = $decoded;
    }
    return $out;
}

function ccPdfInflate(string $data, string $dict): ?string
{
    $flate = strpos($dict, '/FlateDecode') !== false || preg_match('/\/Filter\s*\/Fl\b/', $dict);
    if (!$flate) {
        return $data;
    }
    $out = @gzuncompress($data);
    if ($out === false) {
        $out = @gzinflate($data);
    }
    if ($out === false) {
        return null;
    }
    return ccPdfApplyPredictor($out, $dict);
}

function ccPdfDecodeXrefStream(array $obj, string $decoded): array
{
    $dict = $obj['dict'];
    $w = [1, 2, 1];
    if (preg_match('/\/W\s*\[\s*(\d+)\s+(\d+)\s+(\d+)\s*\]/', $dict, $m)) {
        $w = [(int) $m[1], (int) $m[2], (int) $m[3]];
    }
    $size = 0;
    if (preg_match('/\/Size\s+(\d+)/', $dict, $m)) {
        $size = (int) $m[1];
    }
    $index = [0, $size];
    if (preg_match('/\/Index\s*\[([^\]]+)\]/', $dict, $m)) {
        $index = array_map('intval', preg_split('/\s+/', trim($m[1])));
    }
    $entries = [];
    $pos = 0;
    $row = array_sum($w);
    for ($i = 0; $i < count($index); $i += 2) {
        $start = $index[$i];
        $count = $index[$i + 1] ?? 0;
        for ($n = 0; $n < $count; $n++) {
            $fields = [];
            for ($f = 0; $f < 3; $f++) {
                $width = $w[$f];
                $value = 0;
                if ($width === 0) {
                    $value = $f === 0 ? 1 : 0;
                } else {
                    for ($b = 0; $b < $width; $b++) {
                        $value = ($value << 8) + ord($decoded[$pos++] ?? "\0");
                    }
                }
                $fields[] = $value;
            }
            $entries[$start + $n] = $fields;
        }
    }
    unset($row);
    return $entries;
}

function ccPdfParseTrailerDict(string $dict): array
{
    $out = ['raw' => $dict];
    if (preg_match('/\/Root\s+(\d+)\s+(\d+)\s+R/', $dict, $m)) {
        $out['Root'] = $m[1] . ' ' . $m[2] . ' R';
    }
    if (preg_match('/\/Info\s+(\d+)\s+(\d+)\s+R/', $dict, $m)) {
        $out['Info'] = $m[1] . ' ' . $m[2] . ' R';
    }
    if (preg_match('/\/Encrypt\s+(\d+)\s+(\d+)\s+R/', $dict, $m)) {
        $out['Encrypt'] = [(int) $m[1], (int) $m[2]];
    }
    if (preg_match('/\/Prev\s+(\d+)/', $dict, $m)) {
        $out['Prev'] = (int) $m[1];
    }
    if (preg_match('/\/Size\s+(\d+)/', $dict, $m)) {
        $out['Size'] = (int) $m[1];
    }
    if (preg_match('/\/ID\s*\[\s*<([0-9A-Fa-f]+)>/', $dict, $m)) {
        $out['ID'] = hex2bin($m[1]) ?: '';
    } elseif (preg_match('/\/ID\s*\[\s*\(/', $dict)) {
        $pos = strpos($dict, '/ID');
        $pos = strpos($dict, '(', $pos);
        $out['ID'] = ccPdfReadLiteral($dict, $pos);
    }
    return $out;
}

function ccPdfLoadDocument(string $data): array
{
    if (!preg_match_all('/startxref\s+(\d+)/', $data, $m) || empty($m[1])) {
        throw new RuntimeException('The PDF trailer could not be read.');
    }
    $offset = (int) $m[1][count($m[1]) - 1];
    $objects = [];
    $trailer = [];
    $guard = 0;
    while ($offset > 0 && $guard < 32) {
        $guard++;
        $pos = $offset;
        ccPdfSkipWs($data, $pos);
        $sectionObjects = [];
        $sectionTrailer = '';
        if (substr($data, $pos, 4) === 'xref') {
            $pos += 4;
            while (true) {
                ccPdfSkipWs($data, $pos);
                if (substr($data, $pos, 7) === 'trailer') {
                    $pos += 7;
                    break;
                }
                if (!preg_match('/(\d+)\s+(\d+)/', substr($data, $pos, 40), $hm)) {
                    break;
                }
                $pos += strlen($hm[0]);
                $start = (int) $hm[1];
                $count = (int) $hm[2];
                for ($i = 0; $i < $count; $i++) {
                    ccPdfSkipWs($data, $pos);
                    $line = substr($data, $pos, 20);
                    if (!preg_match('/(\d{10})\s+(\d{5})\s+([nf])/', $line, $em)) {
                        break;
                    }
                    $pos += strlen($em[0]);
                    if ($em[3] === 'n') {
                        $sectionObjects[$start + $i] = ['type' => 1, 'offset' => (int) $em[1], 'gen' => (int) $em[2]];
                    }
                }
            }
            ccPdfSkipWs($data, $pos);
            $sectionTrailer = substr($data, $pos, 2000);
        } else {
            $parsed = ccPdfReadObjectAt($data, $offset);
            if (!$parsed || empty($parsed['is_stream'])) {
                throw new RuntimeException('The PDF cross-reference could not be read.');
            }
            $length = ccPdfParseLength($parsed['dict'], $objects);
            $stream = substr($data, $parsed['stream_at'], max(0, $length));
            $decoded = ccPdfInflate($stream, $parsed['dict']);
            if ($decoded === null) {
                throw new RuntimeException('The PDF cross-reference stream could not be decoded.');
            }
            foreach (ccPdfDecodeXrefStream($parsed, $decoded) as $num => $fields) {
                if (($fields[0] ?? 0) === 1) {
                    $sectionObjects[$num] = ['type' => 1, 'offset' => $fields[1], 'gen' => $fields[2]];
                } elseif (($fields[0] ?? 0) === 2) {
                    $sectionObjects[$num] = ['type' => 2, 'stm' => $fields[1], 'index' => $fields[2], 'gen' => 0];
                }
            }
            $sectionTrailer = $parsed['dict'];
            $objects[(int) $parsed['obj']] = [
                'gen' => (int) $parsed['gen'],
                'dict' => $parsed['dict'],
                'body' => $parsed['dict'],
                'stream' => $stream,
                'is_stream' => true,
                'xref_stream' => true,
            ];
        }
        $parsedTrailer = ccPdfParseTrailerDict($sectionTrailer);
        if (!$trailer) {
            $trailer = $parsedTrailer;
        } elseif (empty($trailer['Encrypt']) && !empty($parsedTrailer['Encrypt'])) {
            $trailer['Encrypt'] = $parsedTrailer['Encrypt'];
        }
        if (empty($trailer['ID']) && !empty($parsedTrailer['ID'])) {
            $trailer['ID'] = $parsedTrailer['ID'];
        }
        if (empty($trailer['Root']) && !empty($parsedTrailer['Root'])) {
            $trailer['Root'] = $parsedTrailer['Root'];
        }
        foreach ($sectionObjects as $num => $meta) {
            if (!empty($objects[$num]['xref_stream'])) {
                continue;
            }
            if (isset($objects[$num]) && empty($objects[$num]['xref_stream'])) {
                continue;
            }
            if (($meta['type'] ?? 0) === 1) {
                $parsed = ccPdfReadObjectAt($data, (int) $meta['offset']);
                if (!$parsed) {
                    continue;
                }
                $stream = null;
                if (!empty($parsed['is_stream'])) {
                    $length = ccPdfParseLength($parsed['dict'], $objects);
                    if ($length < 0) {
                        $length = ccPdfParseLength($parsed['dict'], $sectionObjects);
                    }
                    $stream = $length >= 0 ? substr($data, $parsed['stream_at'], $length) : '';
                }
                $objects[$num] = [
                    'gen' => (int) $parsed['gen'],
                    'dict' => $parsed['dict'],
                    'body' => $parsed['body'],
                    'stream' => $stream,
                    'stream_at' => $parsed['stream_at'] ?? null,
                    'is_stream' => !empty($parsed['is_stream']),
                ];
            } else {
                $objects[$num] = [
                    'gen' => 0,
                    'compressed' => true,
                    'stm' => (int) $meta['stm'],
                    'index' => (int) $meta['index'],
                ];
            }
        }
        $offset = (int) ($parsedTrailer['Prev'] ?? 0);
    }
    foreach ($objects as $num => $obj) {
        if (empty($obj['is_stream']) || !empty($obj['compressed'])) {
            continue;
        }
        $length = ccPdfParseLength((string) ($obj['dict'] ?? ''), $objects);
        if ($length >= 0 && isset($obj['stream_at'])) {
            $objects[$num]['stream'] = substr($data, (int) $obj['stream_at'], $length);
        }
    }
    return ['objects' => $objects, 'trailer' => $trailer, 'raw' => $data];
}

function ccPdfDictString(string $dict, string $key): ?string
{
    $pos = strpos($dict, '/' . $key);
    if ($pos === false) {
        return null;
    }
    $pos += strlen($key) + 1;
    ccPdfSkipWs($dict, $pos);
    if (!isset($dict[$pos])) {
        return null;
    }
    if ($dict[$pos] === '(') {
        return ccPdfReadLiteral($dict, $pos);
    }
    if ($dict[$pos] === '<' && (($pos + 1) >= strlen($dict) || $dict[$pos + 1] !== '<')) {
        return ccPdfReadHex($dict, $pos);
    }
    return null;
}

function ccPdfDictName(string $dict, string $key): string
{
    if (preg_match('/\/' . preg_quote($key, '/') . '\s*\/([A-Za-z0-9]+)/', $dict, $m)) {
        return $m[1];
    }
    return '';
}

function ccPdfDictInt(string $dict, string $key, int $default = 0): int
{
    if (preg_match('/\/' . preg_quote($key, '/') . '\s+(-?\d+)/', $dict, $m)) {
        return (int) $m[1];
    }
    return $default;
}

function ccPdfParseEncrypt(array $objects, array $trailer): array
{
    if (empty($trailer['Encrypt'][0])) {
        throw new RuntimeException('The PDF encryption dictionary is missing.');
    }
    $id = (int) $trailer['Encrypt'][0];
    if (empty($objects[$id]['dict'])) {
        throw new RuntimeException('The PDF encryption dictionary could not be read.');
    }
    $dict = $objects[$id]['dict'];
    $filter = ccPdfDictName($dict, 'Filter');
    if ($filter !== '' && $filter !== 'Standard') {
        throw new RuntimeException('This PDF uses an unsupported security handler.');
    }
    $v = ccPdfDictInt($dict, 'V', 0);
    $r = ccPdfDictInt($dict, 'R', 0);
    $length = ccPdfDictInt($dict, 'Length', $v >= 2 ? 128 : 40);
    $stm = 'rc4';
    $str = 'rc4';
    if ($v >= 4) {
        $stmF = ccPdfDictName($dict, 'StmF') ?: 'Identity';
        $strF = ccPdfDictName($dict, 'StrF') ?: 'Identity';
        $stm = ccPdfCryptMethod($dict, $stmF);
        $str = ccPdfCryptMethod($dict, $strF);
    }
    if ($v >= 5) {
        $stm = 'aes256';
        $str = 'aes256';
        $length = 256;
    }
    $encryptMetadata = true;
    if (preg_match('/\/EncryptMetadata\s+(true|false)/', $dict, $m)) {
        $encryptMetadata = $m[1] === 'true';
    }
    return [
        'id' => $id,
        'V' => $v,
        'R' => $r,
        'P' => ccPdfDictInt($dict, 'P', 0),
        'O' => (string) ccPdfDictString($dict, 'O'),
        'U' => (string) ccPdfDictString($dict, 'U'),
        'OE' => (string) (ccPdfDictString($dict, 'OE') ?? ''),
        'UE' => (string) (ccPdfDictString($dict, 'UE') ?? ''),
        'key_len' => (int) max(5, $length / 8),
        'stm' => $stm,
        'str' => $str,
        'encrypt_metadata' => $encryptMetadata,
    ];
}

function ccPdfCryptMethod(string $encryptDict, string $filterName): string
{
    if ($filterName === '' || $filterName === 'Identity') {
        return 'identity';
    }
    if (preg_match('/\/' . preg_quote($filterName, '/') . '\s*<<(.{0,400})>>/s', $encryptDict, $m)) {
        $cfm = ccPdfDictName($m[1], 'CFM');
        if ($cfm === 'AESV2') {
            return 'aes';
        }
        if ($cfm === 'AESV3') {
            return 'aes256';
        }
        if ($cfm === 'V2') {
            return 'rc4';
        }
    }
    return 'rc4';
}

function ccPdfResolveFileKey(string $password, array $enc, string $fileId): ?string
{
    if ((int) $enc['R'] >= 5) {
        $key = ccPdfComputeKeyR6($password, $enc);
        if ($key !== null) {
            return $key;
        }
        if ($password !== '') {
            return ccPdfComputeKeyR6('', $enc) === null ? null : null;
        }
        return null;
    }
    $key = ccPdfUserPasswordMatches($password, $enc, $fileId);
    if ($key !== null) {
        return $key;
    }
    $recovered = ccPdfOwnerPasswordToUser($password, $enc);
    $candidates = [$recovered, rtrim($recovered, "\0")];
    $pad = ccPdfPadPassword('');
    if (str_ends_with($recovered, substr($pad, 0, 1)) || strlen($recovered) === 32) {
        $candidates[] = $recovered;
    }
    foreach ($candidates as $candidate) {
        $key = ccPdfUserPasswordMatches($candidate, $enc, $fileId);
        if ($key !== null) {
            return $key;
        }
    }
    $trimmed = $recovered;
    $padPos = strpos($recovered, substr($pad, 0, 8));
    if ($padPos !== false) {
        $trimmed = substr($recovered, 0, $padPos);
        return ccPdfUserPasswordMatches($trimmed, $enc, $fileId);
    }
    return null;
}

function ccPdfRewriteStrings(string $body, string $fileKey, int $obj, int $gen, string $method, int $keyLen): string
{
    $out = '';
    $pos = 0;
    $len = strlen($body);
    while ($pos < $len) {
        $c = $body[$pos];
        if ($c === '%') {
            $start = $pos;
            while ($pos < $len && $body[$pos] !== "\n" && $body[$pos] !== "\r") {
                $pos++;
            }
            $out .= substr($body, $start, $pos - $start);
            continue;
        }
        if ($c === '(') {
            $plain = ccPdfReadLiteral($body, $pos);
            $dec = ccPdfDecryptBytes($plain, $fileKey, $obj, $gen, $method, $keyLen);
            $out .= '<' . bin2hex($dec === null ? $plain : $dec) . '>';
            continue;
        }
        if ($c === '<' && ($pos + 1) < $len && $body[$pos + 1] === '<') {
            $out .= '<<';
            $pos += 2;
            continue;
        }
        if ($c === '<') {
            $plain = ccPdfReadHex($body, $pos);
            $dec = ccPdfDecryptBytes($plain, $fileKey, $obj, $gen, $method, $keyLen);
            $out .= '<' . bin2hex($dec === null ? $plain : $dec) . '>';
            continue;
        }
        $out .= $c;
        $pos++;
    }
    return $out;
}

function ccPdfExpandObjectStreams(array &$objects, string $fileKey, array $enc): void
{
    foreach ($objects as $num => $obj) {
        if (empty($obj['compressed'])) {
            continue;
        }
        $stmId = (int) $obj['stm'];
        if (empty($objects[$stmId]['is_stream'])) {
            continue;
        }
        if (empty($objects[$stmId]['decoded'])) {
            $stream = (string) $objects[$stmId]['stream'];
            $method = $enc['stm'];
            if (!$enc['encrypt_metadata'] && strpos((string) $objects[$stmId]['dict'], '/Metadata') !== false) {
                $method = 'identity';
            }
            $dec = ccPdfDecryptBytes($stream, $fileKey, $stmId, (int) $objects[$stmId]['gen'], $method, (int) $enc['key_len']);
            $inflated = $dec === null ? null : ccPdfInflate($dec, (string) $objects[$stmId]['dict']);
            if ($inflated === null) {
                throw new RuntimeException('A compressed PDF object could not be decoded.');
            }
            $objects[$stmId]['decoded'] = $inflated;
            $objects[$stmId]['expanded'] = true;
        }
        $decoded = $objects[$stmId]['decoded'];
        $n = ccPdfDictInt((string) $objects[$stmId]['dict'], 'N', 0);
        $first = ccPdfDictInt((string) $objects[$stmId]['dict'], 'First', 0);
        $pairs = preg_split('/\s+/', trim(substr($decoded, 0, $first)));
        $index = (int) $obj['index'];
        if ($index < 0 || ($index * 2 + 1) >= count($pairs)) {
            continue;
        }
        $rel = (int) $pairs[$index * 2 + 1];
        $next = ($index + 1 < $n) ? (int) $pairs[($index + 1) * 2 + 1] : (strlen($decoded) - $first);
        $body = substr($decoded, $first + $rel, max(0, $next - $rel));
        $objects[$num] = [
            'gen' => 0,
            'dict' => $body,
            'body' => $body,
            'stream' => null,
            'is_stream' => false,
            'from_objstm' => true,
        ];
    }
}

function ccPdfRefreshStreamLengths(array &$doc): void
{
    $raw = (string) ($doc['raw'] ?? '');
    if ($raw === '') {
        return;
    }
    foreach ($doc['objects'] as $num => $obj) {
        if (empty($obj['is_stream']) || !empty($obj['compressed']) || !isset($obj['stream_at'])) {
            continue;
        }
        $length = ccPdfParseLength((string) ($obj['dict'] ?? ''), $doc['objects']);
        if ($length >= 0) {
            $doc['objects'][$num]['stream'] = substr($raw, (int) $obj['stream_at'], $length);
        }
    }
}

function ccPdfWriteUnlocked(array $doc, string $fileKey, array $enc, string $dest): void
{
    $objects = $doc['objects'];
    ccPdfExpandObjectStreams($objects, $fileKey, $enc);
    $doc['objects'] = $objects;
    ccPdfRefreshStreamLengths($doc);
    $objects = $doc['objects'];
    $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
    $offsets = [];
    ksort($objects);
    $max = 0;
    foreach ($objects as $num => $obj) {
        $num = (int) $num;
        $max = max($max, $num);
        if ($num === (int) $enc['id'] || !empty($obj['xref_stream']) || !empty($obj['compressed']) || !empty($obj['expanded'])) {
            continue;
        }
        $gen = (int) ($obj['gen'] ?? 0);
        $methodStr = $enc['str'];
        $methodStm = $enc['stm'];
        if (!$enc['encrypt_metadata'] && strpos((string) ($obj['dict'] ?? ''), '/Metadata') !== false) {
            $methodStm = 'identity';
        }
        $offsets[$num] = strlen($pdf);
        if (!empty($obj['is_stream'])) {
            $stream = (string) ($obj['stream'] ?? '');
            $dec = ccPdfDecryptBytes($stream, $fileKey, $num, $gen, $methodStm, (int) $enc['key_len']);
            if ($dec === null) {
                throw new RuntimeException('The PDF stream could not be decrypted.');
            }
            $dict = !empty($obj['from_objstm'])
                ? (string) $obj['dict']
                : ccPdfRewriteStrings((string) $obj['dict'], $fileKey, $num, $gen, $methodStr, (int) $enc['key_len']);
            if (preg_match('/\/Length\s+\d+\s+\d+\s+R/', $dict)) {
                $dict = preg_replace('/\/Length\s+\d+\s+\d+\s+R/', '/Length ' . strlen($dec), $dict, 1);
            } else {
                $dict = preg_replace('/\/Length\s+\d+/', '/Length ' . strlen($dec), $dict, 1);
            }
            $pdf .= $num . ' ' . $gen . " obj\n" . trim($dict) . "\nstream\n" . $dec . "\nendstream\nendobj\n";
        } else {
            $body = !empty($obj['from_objstm'])
                ? (string) ($obj['body'] ?? '')
                : ccPdfRewriteStrings((string) ($obj['body'] ?? ''), $fileKey, $num, $gen, $methodStr, (int) $enc['key_len']);
            $pdf .= $num . ' ' . $gen . " obj\n" . trim($body) . "\nendobj\n";
        }
    }
    $xref = strlen($pdf);
    $size = $max + 1;
    $pdf .= "xref\n0 " . $size . "\n";
    $pdf .= "0000000000 65535 f \n";
    for ($i = 1; $i < $size; $i++) {
        if (isset($offsets[$i])) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        } else {
            $pdf .= "0000000000 65535 f \n";
        }
    }
    $pdf .= "trailer\n<< /Size " . $size;
    if (!empty($doc['trailer']['Root'])) {
        $pdf .= ' /Root ' . $doc['trailer']['Root'];
    }
    if (!empty($doc['trailer']['Info'])) {
        $pdf .= ' /Info ' . $doc['trailer']['Info'];
    }
    if (!empty($doc['trailer']['ID'])) {
        $hex = bin2hex($doc['trailer']['ID']);
        $pdf .= ' /ID [<' . $hex . '><' . $hex . '>]';
    }
    $pdf .= " >>\nstartxref\n" . $xref . "\n%%EOF";
    if (@file_put_contents($dest, $pdf) === false) {
        throw new RuntimeException('The unlocked PDF could not be saved.');
    }
}

function ccPdfPythonBinary(): string
{
    $candidates = [
        'C:\\Python314\\python.exe',
        'C:\\Python313\\python.exe',
        'C:\\Python312\\python.exe',
        'python',
    ];
    foreach ($candidates as $candidate) {
        if ($candidate === 'python' || is_file($candidate)) {
            return $candidate;
        }
    }
    return 'python';
}

function ccPdfUnlockWithPython(string $src, string $password, string $dest): array
{
    if (!function_exists('proc_open')) {
        return ['ok' => false, 'status' => 'unavailable'];
    }
    $python = ccPdfPythonBinary();
    $script = <<<'PY'
import sys
from pypdf import PdfReader, PdfWriter
src, dest = sys.argv[1], sys.argv[2]
password = sys.stdin.buffer.read().decode("utf-8", "surrogateescape")
reader = PdfReader(src)
if reader.is_encrypted:
    result = reader.decrypt(password)
    if result == 0:
        sys.exit(2)
if len(reader.pages) < 1:
    sys.exit(3)
writer = PdfWriter()
writer.append(reader)
with open(dest, "wb") as fh:
    writer.write(fh)
PY;
    $tmp = tempnam(sys_get_temp_dir(), 'ccpdf');
    if ($tmp === false) {
        return ['ok' => false, 'status' => 'failed'];
    }
    $scriptPath = $tmp . '.py';
    @unlink($tmp);
    if (@file_put_contents($scriptPath, $script) === false) {
        return ['ok' => false, 'status' => 'failed'];
    }
    $cmd = escapeshellarg($python) . ' ' . escapeshellarg($scriptPath) . ' ' . escapeshellarg($src) . ' ' . escapeshellarg($dest);
    $spec = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $proc = @proc_open($cmd, $spec, $pipes, null, null, ['bypass_shell' => true]);
    $status = 'failed';
    $ok = false;
    if (is_resource($proc)) {
        fwrite($pipes[0], $password);
        fclose($pipes[0]);
        stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($proc);
        if ($code === 0 && is_file($dest) && filesize($dest) > 8) {
            $ok = true;
            $status = 'ok';
        } elseif ($code === 2) {
            $status = 'wrong_password';
        } elseif ($code === 3) {
            $status = 'no_content';
        }
    } else {
        $status = 'unavailable';
    }
    @unlink($scriptPath);
    return ['ok' => $ok, 'status' => $status];
}

function ccPdfUnlockedFileIsValid(string $path): bool
{
    if (!is_file($path)) {
        return false;
    }
    $written = (string) file_get_contents($path);
    if (strpos($written, '%PDF-') !== 0 || strpos($written, '/Root') === false) {
        return false;
    }
    if (!preg_match('/trailer\s*<<(.*?)>>\s*startxref/s', $written, $m)) {
        return false;
    }
    return !preg_match('/\/Encrypt\b/', $m[1]);
}

function ccPdfHasPageObjects(string $path): bool
{
    $written = is_file($path) ? (string) file_get_contents($path) : '';
    return (bool) preg_match('/\/Type\s*\/Page\b/', $written);
}

function ccPdfProcessingMessage(Throwable $e): string
{
    $message = $e->getMessage();
    if (stripos($message, 'unsupported') !== false) {
        return 'Unsupported PDF format.';
    }
    if (stripos($message, 'password') !== false) {
        return 'The PDF could not be processed.';
    }
    if (stripos($message, 'trailer') !== false || stripos($message, 'cross-reference') !== false || stripos($message, 'damaged') !== false || stripos($message, 'incomplete') !== false) {
        return 'PDF file is damaged or incomplete.';
    }
    if (stripos($message, 'decrypt') !== false || stripos($message, 'decoded') !== false || stripos($message, 'stream') !== false) {
        return 'The PDF could not be processed.';
    }
    if (stripos($message, 'saved') !== false) {
        return 'The PDF could not be prepared for reading.';
    }
    return 'The PDF could not be processed.';
}

function ccBillOcrUnlockPdf(string $src, string $password, string $dest): array
{
    if (!is_file($src)) {
        return ['ok' => false, 'message' => 'PDF file is damaged or incomplete.'];
    }
    $data = file_get_contents($src);
    if ($data === false || $data === '') {
        return ['ok' => false, 'message' => 'PDF file is damaged or incomplete.'];
    }
    if (strpos($data, '%PDF') !== 0) {
        return ['ok' => false, 'message' => 'Unsupported PDF format.'];
    }
    if (!preg_match('/startxref\s+\d+/', $data) || strpos($data, '%%EOF') === false) {
        return ['ok' => false, 'message' => 'PDF file is damaged or incomplete.'];
    }
    if (!preg_match('/\/Encrypt\s+(\d+\s+\d+\s+R|<<)/', $data)) {
        $parsedPages = null;
        try {
            $plain = ccPdfLoadDocument($data);
            if (empty($plain['trailer']['Root'])) {
                return ['ok' => false, 'message' => 'PDF file is damaged or incomplete.'];
            }
            $parsedPages = false;
            foreach ($plain['objects'] as $obj) {
                $body = (string) ($obj['body'] ?? $obj['dict'] ?? '');
                if (preg_match('/\/Type\s*\/Page\b/', $body)) {
                    $parsedPages = true;
                    break;
                }
                if (!empty($obj['compressed'])) {
                    $parsedPages = null;
                    break;
                }
            }
        } catch (Throwable $e) {
            $parsedPages = null;
        }
        if (!@copy($src, $dest)) {
            return ['ok' => false, 'message' => 'The PDF could not be prepared for reading.'];
        }
        if ($parsedPages === false && !ccPdfHasPageObjects($dest)) {
            @unlink($dest);
            return ['ok' => false, 'message' => 'No readable content found.'];
        }
        return ['ok' => true, 'encrypted' => false];
    }

    $password = (string) $password;
    $authenticated = false;
    $processingError = '';
    try {
        $doc = ccPdfLoadDocument($data);
        $enc = ccPdfParseEncrypt($doc['objects'], $doc['trailer']);
        $fileId = (string) ($doc['trailer']['ID'] ?? '');
        $key = ccPdfResolveFileKey($password, $enc, $fileId);
        if ($key !== null) {
            $authenticated = true;
            ccPdfWriteUnlocked($doc, $key, $enc, $dest);
            if (!ccPdfUnlockedFileIsValid($dest)) {
                throw new RuntimeException('The unlocked PDF is invalid.');
            }
            if (!ccPdfHasPageObjects($dest)) {
                @unlink($dest);
                return ['ok' => false, 'message' => 'No readable content found.'];
            }
            return ['ok' => true, 'encrypted' => true];
        }
    } catch (Throwable $e) {
        $processingError = ccPdfProcessingMessage($e);
        if (is_file($dest)) {
            @unlink($dest);
        }
    }

    $python = ccPdfUnlockWithPython($src, $password, $dest);
    if (!empty($python['ok']) && is_file($dest) && strpos((string) file_get_contents($dest, false, null, 0, 5), '%PDF') === 0) {
        if (!ccPdfHasPageObjects($dest)) {
            @unlink($dest);
            return ['ok' => false, 'message' => 'No readable content found.'];
        }
        return ['ok' => true, 'encrypted' => true];
    }
    if (is_file($dest) && empty($python['ok'])) {
        @unlink($dest);
    }

    if (($python['status'] ?? '') === 'wrong_password' || (!$authenticated && $processingError === '')) {
        if ($password === '') {
            return [
                'ok' => false,
                'needs_password' => true,
                'message' => 'Password required.',
            ];
        }
        return [
            'ok' => false,
            'needs_password' => true,
            'message' => 'Incorrect PDF password.',
        ];
    }
    if (($python['status'] ?? '') === 'no_content') {
        return ['ok' => false, 'message' => 'No readable content found.'];
    }
    if ($processingError !== '') {
        return ['ok' => false, 'message' => $processingError];
    }
    if (($python['status'] ?? '') === 'unavailable') {
        return ['ok' => false, 'message' => 'PDF processing library is unavailable.'];
    }
    if ($password === '') {
        return [
            'ok' => false,
            'needs_password' => true,
            'message' => 'Password required.',
        ];
    }
    return ['ok' => false, 'message' => 'The PDF could not be processed.'];
}
