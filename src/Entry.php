<?php
namespace Thinkawitch\FdtBin;


/**
 * Top-level entry: scalar, list, or group with member fields.
 */
readonly class Entry extends Field
{
    /**
     * @param list<Field>|null $group
     */
    public function __construct(
        string $name,
        int $size,
        int $rep,
        int $level,
        int $members,
        int $type,
        public ?array $group = null,
    ) {
        parent::__construct($name, $size, $rep, $level, $members, $type);
    }

    /**
     * @param list<Field>|null $group
     */
    public static function fromField(Field $f, ?array $group = null): self
    {
        return new self(
            $f->name,
            $f->size,
            $f->rep,
            $f->level,
            $f->members,
            $f->type,
            $group,
        );
    }
}