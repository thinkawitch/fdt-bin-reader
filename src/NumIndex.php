<?php
namespace Thinkawitch\FdtBin;

/**
 * Sorted numeric index (e.g. text-id -> offset) with binary search.
 */
readonly class NumIndex
{
    /**
     * @param list<int> $keys
     * @param list<int> $offs
     */
    public function __construct(
        private array $keys,
        private array $offs,
    ) {}

    public function find(int $k): int
    {
        $lo = 0;
        $hi = count($this->keys) - 1;

        while ($lo <= $hi) {
            $m = ($lo + $hi) >> 1;
            $key = $this->keys[$m];

            if ($key === $k) {
                return $this->offs[$m];
            }
            if ($key < $k) {
                $lo = $m + 1;
            } else {
                $hi = $m - 1;
            }
        }

        return -1;
    }
}