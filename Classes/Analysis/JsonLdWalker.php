<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Analysis;

/**
 * Flattens JSON-LD into its individual nodes.
 *
 * Real markup nests: "@graph" holds a list of entities, a Course carries its
 * CourseInstance, an Offer sits inside a product. Looking only at the top level
 * of each script block - which two checks used to do - reports a perfectly well
 * described page as untyped.
 */
final readonly class JsonLdWalker
{
    private const MAXIMUM_DEPTH = 10;

    /**
     * Every object node in document order, each with the schema type in effect
     * for it (its own, or the nearest one above it).
     *
     * @param list<array<string, mixed>> $blocks
     * @return list<array{node: array<string, mixed>, type: string}>
     */
    public function flatten(array $blocks): array
    {
        $nodes = [];
        foreach ($blocks as $block) {
            $this->walk($block, '', $nodes, 0);
        }

        return $nodes;
    }

    /**
     * Every type declared anywhere in the markup.
     *
     * @param list<array<string, mixed>> $blocks
     * @return list<string>
     */
    public function collectTypes(array $blocks): array
    {
        $types = [];
        foreach ($this->flatten($blocks) as $entry) {
            foreach ($this->readTypes($entry['node']) as $type) {
                $types[] = $type;
            }
        }

        return array_values(array_unique($types));
    }

    /**
     * @param list<array<string, mixed>> $blocks
     * @param list<string> $properties
     */
    public function hasAnyProperty(array $blocks, array $properties): bool
    {
        foreach ($this->flatten($blocks) as $entry) {
            foreach ($properties as $property) {
                if (isset($entry['node'][$property])) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param list<array<string, mixed>> $blocks
     * @param list<string> $properties
     * @return list<array{property: string, value: mixed, type: string}>
     */
    public function collectProperties(array $blocks, array $properties): array
    {
        $found = [];
        foreach ($this->flatten($blocks) as $entry) {
            foreach ($properties as $property) {
                if (!isset($entry['node'][$property])) {
                    continue;
                }

                $found[] = [
                    'property' => $property,
                    'value' => $entry['node'][$property],
                    'type' => $entry['type'],
                ];
            }
        }

        return $found;
    }

    /**
     * @param list<array{node: array<string, mixed>, type: string}> $nodes
     */
    private function walk(mixed $value, string $inheritedType, array &$nodes, int $depth): void
    {
        if ($depth > self::MAXIMUM_DEPTH || !is_array($value)) {
            return;
        }

        if (array_is_list($value)) {
            foreach ($value as $item) {
                $this->walk($item, $inheritedType, $nodes, $depth + 1);
            }

            return;
        }

        /** @var array<string, mixed> $value */
        $ownTypes = $this->readTypes($value);
        $type = $ownTypes[0] ?? $inheritedType;

        $nodes[] = ['node' => $value, 'type' => $type];

        foreach ($value as $key => $child) {
            if ($key === '@type' || !is_array($child)) {
                continue;
            }

            $this->walk($child, $type, $nodes, $depth + 1);
        }
    }

    /**
     * @param array<string, mixed> $node
     * @return list<string>
     */
    private function readTypes(array $node): array
    {
        $type = $node['@type'] ?? null;

        if (is_string($type) && $type !== '') {
            return [$type];
        }

        if (!is_array($type)) {
            return [];
        }

        $types = [];
        foreach ($type as $candidate) {
            if (is_string($candidate) && $candidate !== '') {
                $types[] = $candidate;
            }
        }

        return $types;
    }
}
