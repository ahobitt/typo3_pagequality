<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Model;

/**
 * Points at the record (and optionally the field) an editor has to change in
 * order to resolve a finding. This is what turns a rating into something
 * actionable: the backend renders it as a direct edit link.
 */
final readonly class EditTarget
{
    /**
     * @param non-empty-string $table
     */
    private function __construct(
        public string $table,
        public int $uid,
        public ?string $field = null,
    ) {}

    public static function pageProperties(int $pageUid, ?string $field = null): self
    {
        return new self('pages', $pageUid, $field);
    }

    public static function contentElement(int $contentUid): self
    {
        return new self('tt_content', $contentUid);
    }

    public static function fileReference(int $referenceUid): self
    {
        return new self('sys_file_reference', $referenceUid);
    }

    /**
     * For findings that come from another extension and name their own table.
     *
     * @param non-empty-string $table
     */
    public static function record(string $table, int $uid, ?string $field = null): self
    {
        return new self($table, $uid, $field);
    }
}
