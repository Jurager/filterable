<?php

declare(strict_types=1);

namespace Jurager\Filterable\Parsing;

use Jurager\Filterable\Exceptions\InvalidEncodingException;
use Jurager\Filterable\Support\FilterOperator;
use Jurager\Filterable\Support\ParsedFilters;

/** Transform raw filter input into a structured ParsedFilters instance. */
class FilterParser
{
    /** Parse raw filter input into a structured ParsedFilters instance. */
    public function parse(array $raw, array $filterable): ParsedFilters
    {
        if (! mb_check_encoding($raw, 'UTF-8')) {
            throw new InvalidEncodingException();
        }

        $orGroups  = $this->extractOrGroups($raw);
        $andGroups = $this->extractAndGroups($raw);

        $filters  = self::flatten($this->removeEmptyValues($raw));
        $included = $this->extractIncludedFilters($filters);

        $cleanOrGroups = [];
        foreach ($orGroups as $group) {
            $cleaned = self::flatten($this->removeEmptyValues($group));
            if (! empty($cleaned)) {
                $cleanOrGroups[] = $cleaned;
            }
        }

        $cleanAndGroups = [];
        foreach ($andGroups as $group) {
            $cleaned = self::flatten($this->removeEmptyValues($group));
            if (! empty($cleaned)) {
                $cleanAndGroups[] = $cleaned;
            }
        }

        return new ParsedFilters(
            filters:   $filters,
            orGroups:  $cleanOrGroups,
            andGroups: $cleanAndGroups,
            included:  $included,
            allowed:   $this->resolveAllowed($filterable),
        );
    }

    /** Recursively remove null and empty-string values from a filter array. */
    private function removeEmptyValues(array $filters): array
    {
        $result = [];

        foreach ($filters as $key => $value) {
            $cleaned = $this->cleanValue($value);

            if ($cleaned !== null) {
                $result[$key] = $cleaned;
            }
        }

        return $result;
    }

    /** Clean a single filter value, returning null when it should be dropped. */
    private function cleanValue(mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_array($value)) {
            $cleaned = [];

            if (array_is_list($value)) {
                foreach ($value as $v) {
                    if ($v !== null && $v !== '') {
                        $cleaned[] = $v;
                    }
                }

                return empty($cleaned) ? null : $cleaned;
            }

            foreach ($value as $k => $v) {
                $cv = $this->cleanValue($v);

                if ($cv !== null) {
                    $cleaned[$k] = $cv;
                }
            }

            return empty($cleaned) ? null : $cleaned;
        }

        return $value;
    }

    /** Flatten bracket-format paths of any depth to dot notation; the later of two equal paths wins. */
    public static function flatten(array $filters, string $prefix = ''): array
    {
        $result = [];

        foreach ($filters as $key => $value) {
            $path = $prefix === '' ? $key : "{$prefix}.{$key}";

            if (is_string($path) && is_array($value) && ! array_is_list($value) && ! self::allKeysAreOperators($value)) {
                foreach (self::flatten($value, $path) as $nestedPath => $nestedValue) {
                    $result[$nestedPath] = $nestedValue;
                }
            } else {
                $result[$path] = $value;
            }
        }

        return $result;
    }

    /** Check whether all keys in an array are known filter operator aliases. */
    private static function allKeysAreOperators(array $value): bool
    {
        if (empty($value)) {
            return false;
        }

        foreach ($value as $key => $_) {
            if (! FilterOperator::isAlias((string) $key)) {
                return false;
            }
        }

        return true;
    }

    /** Extract and remove OR groups from the raw filter array. */
    private function extractOrGroups(array &$raw): array
    {
        if (! isset($raw['or'])) {
            return [];
        }

        $or = $raw['or'];
        unset($raw['or']);

        if (! is_array($or) || empty($or)) {
            return [];
        }

        if (array_is_list($or)) {
            $result = [];
            foreach ($or as $group) {
                if (is_array($group) && ! empty($group)) {
                    $result[] = $group;
                }
            }
            return $result;
        }

        $allOperators = true;
        foreach ($or as $key => $_) {
            if (! in_array((string) $key, FilterOperator::aliases(), true)) {
                $allOperators = false;
                break;
            }
        }

        if ($allOperators) {
            return [];
        }

        $result = [];
        foreach ($or as $field => $value) {
            $result[] = [(string) $field => $value];
        }

        return $result;
    }

    /** Extract and remove AND groups from the raw filter array. */
    private function extractAndGroups(array &$raw): array
    {
        if (! isset($raw['and'])) {
            return [];
        }

        $and = $raw['and'];
        unset($raw['and']);

        if (! is_array($and) || ! array_is_list($and)) {
            return [];
        }

        $result = [];
        foreach ($and as $group) {
            if (is_array($group) && ! empty($group)) {
                $result[] = $group;
            }
        }

        return $result;
    }

    /** Extract and remove included relation filters from the flattened filter array. */
    private function extractIncludedFilters(array &$filters): array
    {
        $included = ParsedFilters::extractIncluded($filters);

        foreach (array_keys($included) as $key) {
            unset($filters[ParsedFilters::INCLUDED_PREFIX . $key]);
        }

        return $included;
    }

    /** Resolve the allowed field map from the $filterable declaration. */
    private function resolveAllowed(array $filterable): array
    {
        $allowed = [];

        foreach ($filterable as $key => $config) {
            if (is_int($key)) {
                $allowed[$config] = ['eq'];
            } else {
                $allowed[$key] = $config;
            }
        }

        return $allowed;
    }
}