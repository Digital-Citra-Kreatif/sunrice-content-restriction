<?php

declare(strict_types=1);

namespace Sunrice\ContentRestriction\Editor;

use Sunrice\Admin\Resources\Forms\Field;
use Sunrice\Admin\Resources\Forms\NumberInput;
use Sunrice\Admin\Resources\Forms\Select;
use Sunrice\Admin\Resources\Forms\Textarea;
use Sunrice\Admin\Resources\Forms\TextInput;

/** @internal */
final class PreviewFields
{
    public const DEFAULTS = ['preview' => 'none', 'source' => 'body', 'paragraphs' => 1, 'words' => 50, 'percent' => 20, 'excerpt' => ''];

    /** @return list<Field> */
    public static function make(): array
    {
        $mode = 'preview';

        return [
            Select::make($mode)->label('Public preview')->span(2)->options([
                'inherit' => 'Use collection settings',
                'none' => 'No preview', 'paragraphs' => 'First paragraphs', 'words' => 'First words', 'percent' => 'Percentage of words',
                'manual' => 'Manual excerpt', 'divider' => 'Before the paywall divider',
            ])->default('inherit')->help('For restricted pages only. A preview replaces the redirect with a sign-in message.'),
            TextInput::make('source')->label('Source field')->span(2)->default('body')->rules(['regex:/^[a-zA-Z_][a-zA-Z0-9_]*$/'])->maxLength(100)
                ->help('Use a rich text or text field handle. For manual excerpts use a dedicated field, such as intro.'),
            NumberInput::make('paragraphs')->label('Paragraphs')->integer()->min(1)->max(100)->default(1)->showWhen($mode, 'paragraphs'),
            NumberInput::make('words')->label('Words')->integer()->min(1)->max(5000)->default(50)->showWhen($mode, 'words'),
            NumberInput::make('percent')->label('Percentage')->integer()->min(1)->max(99)->default(20)->showWhen($mode, 'percent'),
            Textarea::make('excerpt')->label('Public excerpt')->span(2)->maxLength(5000)->showWhen($mode, 'manual')
                ->help('Plain text shared across translations. Leave blank to use a dedicated excerpt field.'),
        ];
    }

    /** @param array<string,mixed> $values
     * @return array<string,mixed>|null */
    public static function from(array $values): ?array
    {
        return ($values['preview'] ?? 'inherit') === 'inherit' ? null : array_intersect_key(array_filter($values, fn ($v) => $v !== null), self::DEFAULTS);
    }
}
