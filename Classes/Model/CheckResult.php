<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Model;

use Ahobitt\PageQuality\Enum\Dimension;
use Ahobitt\PageQuality\Enum\Severity;

/**
 * The outcome of a single check.
 *
 * Messages are stored as translation keys, never as rendered text, so that the
 * same stored report can be displayed in any backend language.
 */
final readonly class CheckResult
{
    /**
     * @param non-empty-string $checkIdentifier
     * @param non-empty-string $messageKey
     * @param list<string> $messageArguments
     * @param positive-int $weight
     */
    private function __construct(
        public string $checkIdentifier,
        public Dimension $dimension,
        public Severity $severity,
        public string $messageKey,
        public array $messageArguments = [],
        public ?EditTarget $editTarget = null,
        public int $weight = 1,
    ) {}

    /**
     * @param non-empty-string $checkIdentifier
     * @param non-empty-string $messageKey
     * @param list<string> $messageArguments
     * @param positive-int $weight
     */
    public static function create(
        string $checkIdentifier,
        Dimension $dimension,
        Severity $severity,
        string $messageKey,
        array $messageArguments = [],
        ?EditTarget $editTarget = null,
        int $weight = 1,
    ): self {
        return new self(
            $checkIdentifier,
            $dimension,
            $severity,
            $messageKey,
            $messageArguments,
            $editTarget,
            $weight,
        );
    }

    /**
     * Rebuilds a result from its stored form. Unknown or malformed entries are
     * rejected rather than guessed at.
     *
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): ?self
    {
        $identifier = is_string($data['checkIdentifier'] ?? null) ? $data['checkIdentifier'] : '';
        $messageKey = is_string($data['messageKey'] ?? null) ? $data['messageKey'] : '';
        $dimension = Dimension::tryFrom((string)($data['dimension'] ?? ''));
        $severity = Severity::tryFrom((string)($data['severity'] ?? ''));

        if ($identifier === '' || $messageKey === '' || $dimension === null || $severity === null) {
            return null;
        }

        $arguments = [];
        foreach (is_array($data['messageArguments'] ?? null) ? $data['messageArguments'] : [] as $argument) {
            if (is_scalar($argument)) {
                $arguments[] = (string)$argument;
            }
        }

        $weight = (int)($data['weight'] ?? 1);

        return new self(
            $identifier,
            $dimension,
            $severity,
            $messageKey,
            $arguments,
            self::editTargetFromArray($data['editTarget'] ?? null),
            max(1, $weight),
        );
    }

    private static function editTargetFromArray(mixed $data): ?EditTarget
    {
        if (!is_array($data)) {
            return null;
        }

        $table = $data['table'] ?? '';
        $uid = $data['uid'] ?? 0;

        if (!is_string($table) || $table === '' || !is_numeric($uid) || (int)$uid <= 0) {
            return null;
        }

        $field = $data['field'] ?? null;

        return EditTarget::record(
            $table,
            (int)$uid,
            is_string($field) && $field !== '' ? $field : null,
        );
    }

    /**
     * @return array{
     *     checkIdentifier: string,
     *     dimension: string,
     *     severity: string,
     *     messageKey: string,
     *     messageArguments: list<string>,
     *     weight: int,
     *     editTarget: array{table: string, uid: int, field: string|null}|null
     * }
     */
    public function toArray(): array
    {
        return [
            'checkIdentifier' => $this->checkIdentifier,
            'dimension' => $this->dimension->value,
            'severity' => $this->severity->value,
            'messageKey' => $this->messageKey,
            'messageArguments' => $this->messageArguments,
            'weight' => $this->weight,
            'editTarget' => $this->editTarget === null ? null : [
                'table' => $this->editTarget->table,
                'uid' => $this->editTarget->uid,
                'field' => $this->editTarget->field,
            ],
        ];
    }
}
