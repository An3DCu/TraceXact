<?php

declare(strict_types=1);

namespace TraceXact\Docs;

use OpenApi\Annotations\OpenApi;
use OpenApi\Annotations\PathItem;
use OpenApi\Annotations\Tag;
use OpenApi\Generator;
use Psr\Log\AbstractLogger;
use Psr\Log\LogLevel;
use RuntimeException;
use Stringable;

/**
 * This class builds docs/openapi.yaml from the attributes in src/. Only a dev install has
 * swagger-php.
 */
final class SpecFile
{
    public static function path(): string
    {
        return rtrim(dirname(__DIR__, 3), '/') . '/docs/openapi.yaml';
    }

    /**
     * A warning or an error from swagger-php stops the build. A spec with a warning has a gap.
     */
    public static function build(): string
    {
        $warnings = new class extends AbstractLogger {
            /** @var list<string> */
            public array $lines = [];

            public function log($level, string|Stringable $message, array $context = []): void
            {
                // Debug and info lines only say which file is being read.
                if (!in_array($level, [LogLevel::DEBUG, LogLevel::INFO], true)) {
                    $this->lines[] = (is_string($level) ? $level : 'log') . ": {$message}";
                }
            }
        };

        $openApi = (new Generator($warnings))
            ->setVersion('3.2.0')
            ->generate([dirname(__DIR__)]);

        if ($openApi === null || $warnings->lines !== []) {
            throw new RuntimeException("swagger-php didn't finish cleanly.\n" . implode("\n", $warnings->lines));
        }

        self::sortPaths($openApi);

        return $openApi->toYaml();
    }

    /**
     * swagger-php writes the paths in the order it reads the files. They go in the tags' order
     * instead. Paths under one tag keep the order they had.
     */
    private static function sortPaths(OpenApi $openApi): void
    {
        // swagger-php marks a field it never filled with Generator::UNDEFINED.
        $tags = Generator::isDefault($openApi->tags) ? [] : $openApi->tags;
        $order = array_flip(array_map(static fn(Tag $tag): string => (string) $tag->name, $tags));
        $paths = Generator::isDefault($openApi->paths) ? [] : $openApi->paths;

        usort(
            $paths,
            static fn(PathItem $a, PathItem $b): int => ($order[self::tag($a)] ?? PHP_INT_MAX)
                <=> ($order[self::tag($b)] ?? PHP_INT_MAX),
        );

        $openApi->paths = $paths;
    }

    private static function tag(PathItem $path): string
    {
        foreach ([$path->get, $path->post, $path->put, $path->patch, $path->delete] as $operation) {
            if (
                !Generator::isDefault($operation)
                && !Generator::isDefault($operation->tags)
                && isset($operation->tags[0])
            ) {
                return (string) $operation->tags[0];
            }
        }

        return '';
    }
}
