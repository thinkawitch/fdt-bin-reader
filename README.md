# fdt-bin-reader

PHP class to read .fdt / .bin / .pnt binary files. 

TypeScript / node.js original code, taken and converted into php from:
[complex256/etna](https://github.com/complex256/etna)


## Requirements
- PHP 8.3+
- mb_string

## Installation

```bash
composer require thinkawitch/fdt-bin-reader
```


## Basic usage

```php
use Thinkawitch\FdtBin\FdtBinReader;
$reader = new FdtBinReader();
$rows = $reader->loadWhole('./', 'vb.fdt', 'vb.bin');
```

`loadWhole()` loads the whole table into memory — fine for small tables, but it will not scale to big files.

### Big files: read records one by one

For large `.bin` files use `open()`, which returns a `RecordStream`. The file is read in 1 MiB chunks and decoded record by record, so memory usage stays flat no matter how big the file is:

```php
$stream = $reader->open('./', 'fpreis.fdt', 'fpreis.bin');
foreach ($stream as $i => $decoded) {
    print_r($decoded->rec);
}
$stream->close();
```

### Random access (seeking)

`RecordStream::seek($offset)` jumps directly to an absolute byte offset in the `.bin` file and reads the record that starts there. This makes index files usable with big data: parse a `.pnt` or numeric index, look up the offset for a key, then seek straight to it instead of scanning from the start.

```php
$pnt = $reader->parsePnt($reader->bytes('./', 'fpreis.pnt'), 14);
$offset = $pnt->offs[$someIndex];
$stream = $reader->open('./', 'fpreis.fdt', 'fpreis.bin');
$stream->seek($offset);
$decoded = $stream->current(); // the record at that offset
```

## Examples

See the [`examples` directory](examples/) for more.


