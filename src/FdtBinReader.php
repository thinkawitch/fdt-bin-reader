<?php
namespace Thinkawitch\FdtBin;

use RuntimeException;
use ValueError;

/**
 * Catalog tables: definitions (.fdt), records (.BIN), and indexes (.pnt).
 */
final class FdtBinReader
{
    private const int T_FIXSTR = 0x12;
    private const int T_INT    = 0x14;
    private const int T_INT32  = 0x16;
    private const int T_BYTE   = 0x18;
    private const int T_VARSTR = 0x22;
    private const int T_VARINT = 0x26;

    private const int LEVEL_GROUP = 1;
    private const int LEVEL_LIST  = 2;

    private string $codepage = 'Windows-1252';

    /**
     * Codepage for strings that are not UTF-8 (the current language's ANSI codepage).
     */
    public function setCodepage(string $label): void
    {
        try {
            // Validate that mbstring recognizes the encoding label
            mb_convert_encoding('', 'UTF-8', $label);
            $this->codepage = $label;
        } catch (ValueError) {
            $this->codepage = 'Windows-1252';
        }
    }

    public static function u16(string $b, int $p): int
    {
        return ord($b[$p]) | (ord($b[$p + 1]) << 8);
    }

    public static function u32(string $b, int $p): int
    {
        return ord($b[$p])
            | (ord($b[$p + 1]) << 8)
            | (ord($b[$p + 2]) << 16)
            | (ord($b[$p + 3]) << 24);
    }

    public static function cstr(string $b, int $s, int $e): string
    {
        $slice = substr($b, $s, $e - $s);
        $nullPos = strpos($slice, "\0");

        return $nullPos === false ? $slice : substr($slice, 0, $nullPos);
    }

    /**
     * .fdt: u16 magic, u16 nTop, u16 nFields, u16 ?, bin name @8, pnt name @0x15,
     * key names @0x2c, then nFields x 13-byte field entries @0x38.
     */
    public function parseFdt(string $b): Fdt
    {
        $nFields = self::u16($b, 4);
        $fields = [];

        for ($i = 0, $off = 0x38; $i < $nFields; $i++, $off += 13) {
            $fields[] = new Field(
                name: self::cstr($b, $off, $off + 2),
                size: self::u16($b, $off + 3),
                rep: self::u16($b, $off + 5),
                level: self::u16($b, $off + 7),
                members: self::u16($b, $off + 9),
                type: self::u16($b, $off + 11),
            );
        }

        $entries = [];
        $totalFields = count($fields);

        for ($i = 0; $i < $totalFields;) {
            $f = $fields[$i];
            if ($f->level === self::LEVEL_GROUP) {
                $groupMembers = array_slice($fields, $i + 1, $f->members);
                $entries[] = Entry::fromField($f, $groupMembers);
                $i += 1 + $f->members;
            } else {
                $entries[] = Entry::fromField($f);
                $i++;
            }
        }

        // Up to four key field names in 3-byte slots ("A0\0A1\0").
        $keyNames = [];
        for ($o = 0x2C; $o < 0x38; $o += 3) {
            $k = self::cstr($b, $o, $o + 2);
            if ($k !== '') {
                $keyNames[] = $k;
            }
        }

        return new Fdt(
            bin: self::cstr($b, 8, 0x15),
            pnt: self::cstr($b, 0x15, 0x22),
            keys: $keyNames[0] ?? '',
            keyNames: $keyNames,
            fields: $fields,
            entries: $entries,
        );
    }

    /**
     * Record: u16 length, u8 bitmap byte count, bitmap (MSB-first over top-level entries),
     * then each present entry: scalar | list (u8 count + scalars) | group (u8 count + member scalars).
     */
    public function decodeRecord(string $b, int $p, Fdt $fdt): Decoded
    {
        $len = self::u16($b, $p);
        $end = $p + 2 + $len;
        $nb = ord($b[$p + 2]);
        $bm = $p + 3;
        $cursor = $bm + $nb;

        $rec = [];
        $entries = $fdt->entries;
        $count = count($entries);

        for ($i = 0; $i < $count; $i++) {
            $byte = $i >> 3;
            if ($byte >= $nb || !(ord($b[$bm + $byte]) & (0x80 >> ($i & 7)))) {
                continue;
            }
            $rec[$entries[$i]->name] = $this->entryValue($b, $cursor, $entries[$i]);
        }

        return new Decoded($rec, $end);
    }

    /**
     * Some tables (rnr, notiz, tsxref) have no presence bitmap: every top-level entry is present.
     */
    public function decodeFlat(string $b, int $p, Fdt $fdt): Decoded
    {
        $len = self::u16($b, $p);
        $end = $p + 2 + $len;
        $cursor = $p + 2;

        $rec = [];
        foreach ($fdt->entries as $f) {
            $rec[$f->name] = $this->entryValue($b, $cursor, $f);
        }

        return new Decoded($rec, $end);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function decodeAll(
        string $b,
        Fdt $fdt,
        int $start = 0,
        ?int $stop = null,
        bool $flat = false,
    ): array
    {
        $stop ??= strlen($b);
        $out = [];

        for ($p = $start; $p < $stop;) {
            $decoded = $flat
                ? $this->decodeFlat($b, $p, $fdt)
                : $this->decodeRecord($b, $p, $fdt);

            if ($decoded->next <= $p) {
                break;
            }
            $out[] = $decoded->rec;
            $p = $decoded->next;
        }

        return $out;
    }

    /**
     * .pnt: fixed entries of key bytes + u32 offset. keyLen = size of the first key field.
     */
    public function parsePnt(string $b, int $keyLen, bool $numericKey = false): Pnt
    {
        $w = $keyLen + 4;
        $n = intdiv(strlen($b), $w);
        $keys = [];
        $offs = [];

        for ($i = 0; $i < $n; $i++) {
            $p = $i * $w;
            $keys[] = $numericKey ? self::u32($b, $p) : self::cstr($b, $p, $p + $keyLen);
            $offs[] = self::u32($b, $p + $keyLen);
        }

        return new Pnt($keys, $offs);
    }

    /**
     * Builds a binary-searchable numeric index from 8-byte (u32 key, u32 offset) pairs.
     */
    public function numIndex(string $b): NumIndex
    {
        $n = strlen($b) >> 3;
        $keys = [];
        $offs = [];

        for ($i = 0; $i < $n; $i++) {
            $keys[] = self::u32($b, $i * 8);
            $offs[] = self::u32($b, $i * 8 + 4);
        }

        return new NumIndex($keys, $offs);
    }

    private function decodeString(string $b, int $s, int $e): string
    {
        $len = $e - $s;
        if ($len <= 0) {
            return '';
        }

        $slice = substr($b, $s, $len);

        // Fast path for pure ASCII
        if (mb_check_encoding($slice, 'ASCII')) {
            return $slice;
        }

        // Newer dictionaries are UTF-8; older tables use the language's ANSI codepage.
        if (mb_check_encoding($slice, 'UTF-8')) {
            return $slice;
        }

        return mb_convert_encoding($slice, 'UTF-8', $this->codepage);
    }

    private function scalar(string $b, int &$p, Field $f): string|int
    {
        $s = $f->size;

        switch ($f->type) {
            case self::T_FIXSTR:
                $p += $s;
                return $this->decodeString($b, $p - $s, $p);

            case self::T_INT:
            case self::T_INT32:
            case self::T_BYTE:
                $v = 0;
                for ($i = $s - 1; $i >= 0; $i--) {
                    $v = ($v << 8) | ord($b[$p + $i]);
                }
                $p += $s;
                return $v;
            case self::T_VARSTR:
                $n = ord($b[$p]);
                $p += 1 + $n;
                return $this->decodeString($b, $p - $n, $p);
            case self::T_VARINT:
                $n = ord($b[$p]);
                $v = 0;
                for ($i = $n; $i >= 1; $i--) {
                    $v = ($v << 8) | ord($b[$p + $i]);
                }
                $p += 1 + $n;
                return $v;
            default:
                throw new RuntimeException(
                    sprintf('unknown field type 0x%x (%s)', $f->type, $f->name)
                );
        }
    }
    private function entryValue(string $b, int &$p, Entry $f): mixed
    {
        if ($f->group !== null) {
            $cnt = ord($b[$p++]);
            $els = [];
            for ($k = 0; $k < $cnt; $k++) {
                $el = [];
                foreach ($f->group as $m) {
                    $el[$m->name] = $this->scalar($b, $p, $m);
                }
                $els[] = $el;
            }
            return $els;
        }
        if ($f->level === self::LEVEL_LIST) {
            $cnt = ord($b[$p++]);
            $vals = [];
            for ($k = 0; $k < $cnt; $k++) {
                $vals[] = $this->scalar($b, $p, $f);
            }
            return $vals;
        }
        return $this->scalar($b, $p, $f);
    }

    /**
     * Reads a file from a directory into a binary string, or returns null if missing.
     */
    public function bytes(string $dir, string $name): ?string
    {
        $path = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . $name;

        if (!is_file($path)) {
            return null;
        }

        $data = file_get_contents($path);

        return $data !== false ? $data : null;
    }

    /**
     * Loads and decodes an entire table from its .fdt and .BIN files.
     *
     * @return list<array<string, mixed>>
     */
    public function loadWhole(
        string $dir,
        string $fdtName,
        string $binName,
        bool $flat = false,
    ): array
    {
        $f = $this->bytes($dir, $fdtName);
        $b = $this->bytes($dir, $binName);

        if ($f === null || $b === null) {
            return [];
        }

        return $this->decodeAll($b, $this->parseFdt($f), 0, strlen($b), $flat);
    }

    public function open(
        string $dir,
        string $fdtName,
        string $binName,
        bool $flat = false,
    ): ?RecordStream
    {
        $fdtData = $this->bytes($dir, $fdtName);
        if ($fdtData === null) {
            throw new RuntimeException('incorrect .fdt file');
        }
        $binPath = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . $binName;
        if (!is_file($binPath)) {
            throw new RuntimeException('incorrect .bin file');
        }
        $binHandler = fopen($binPath, 'rb');
        if ($binHandler === false) {
            throw new RuntimeException('cannot open .bin file');
        }
        $fdt = $this->parseFdt($fdtData);
        return new RecordStream($this, $binHandler, $fdt, $flat);
    }
}