<?php
namespace Thinkawitch\FdtBin;


/**
 * Decoded record and next byte offset.
 */
readonly class Decoded
{
    /**
     * @param array<string, mixed> $rec
     */
    public function __construct(
        public array $rec,
        public int $next,
    ) {}
}