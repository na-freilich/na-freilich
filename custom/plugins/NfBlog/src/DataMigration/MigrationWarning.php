<?php declare(strict_types=1);

namespace NaFreilich\Blog\DataMigration;

/**
 * Builds the messages shown in the analysis and stored with a run.
 *
 * `code` is the snippet key in the administration (`nf-blog.migration.messages.<code>`),
 * `message` is the English fallback used on the command line.
 *
 * @phpstan-type Warning array{level: string, code: string, message: string, parameters: array<string, scalar|null>, entity: string|null, sourceId: string|null, label: string|null, targetId: string|null}
 */
final class MigrationWarning
{
    public const INFO = 'info';
    public const WARNING = 'warning';
    public const ERROR = 'error';

    private function __construct()
    {
    }

    /**
     * @param array<string, scalar|null> $parameters replace `{name}` in the message
     *
     * @return Warning
     */
    public static function create(
        string $level,
        string $code,
        string $message,
        array $parameters = [],
        ?string $entity = null,
        ?string $sourceId = null,
        ?string $label = null,
    ): array {
        return [
            'level' => $level,
            'code' => $code,
            'message' => self::interpolate($message, $parameters),
            'parameters' => $parameters,
            'entity' => $entity,
            'sourceId' => $sourceId,
            'label' => $label,
            // id of the imported record in the blog, set once it is written
            'targetId' => null,
        ];
    }

    /**
     * @param array<string, scalar|null> $parameters
     */
    private static function interpolate(string $message, array $parameters): string
    {
        $replace = [];
        foreach ($parameters as $name => $value) {
            $replace['{' . $name . '}'] = (string) $value;
        }

        return strtr($message, $replace);
    }
}
