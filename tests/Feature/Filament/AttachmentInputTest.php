<?php

use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Wotz\MediaLibrary\Filament\AttachmentInput;
use Wotz\MediaLibrary\Models\Attachment;
use Wotz\MediaLibrary\Tests\Fixtures\Livewire\AttachmentInputComponent;
use Wotz\MediaLibrary\Tests\Fixtures\Livewire\ConditionalFormatsAttachmentInputComponent;
use Wotz\MediaLibrary\Tests\Fixtures\TestFormats\TestBanner;
use Wotz\MediaLibrary\Tests\Fixtures\TestFormats\TestHero;

uses(RefreshDatabase::class);

it('hints at the minimum source size and the format count', function () {
    $field = AttachmentInput::make('image')
        ->allowedFormats([TestHero::class, TestBanner::class]);

    expect($field->getHint())->toBe('at least 200 × 100 px · 2 formats');
});

it('accepts a closure for the allowed formats', function () {
    $field = AttachmentInput::make('image')
        ->allowedFormats(fn (): array => [TestHero::class]);

    expect($field->getAllowedFormats())->toBe([TestHero::class])
        ->and($field->getHint())->toBe('100 × 100 px');
});

it('resolves closure formats against sibling fields', function () {
    Livewire::test(ConditionalFormatsAttachmentInputComponent::class)
        ->assertSee('200 × 50 px')
        ->set('data.orientation', 'portrait')
        ->assertSee('100 × 100 px')
        ->assertDontSee('200 × 50 px');
});

it('hints nothing when no formats apply', function (AttachmentInput $field) {
    expect($field->getHint())->toBeNull();
})->with([
    'disableFormatter()' => fn () => AttachmentInput::make('image')->disableFormatter(),
    'allowedFormats([])' => fn () => AttachmentInput::make('image')->allowedFormats([]),
]);

it('keeps a developer set hint', function () {
    $field = AttachmentInput::make('image')
        ->allowedFormats([TestHero::class])
        ->hint('Square images only');

    expect($field->getHint())->toBe('Square images only');
});

it('renders the hint on the field, next to the label', function () {
    Livewire::test(AttachmentInputComponent::class)
        ->assertSee('at least 200 × 100 px · 2 formats')
        // The class pulls the hint back towards the label, see plugin.css.
        ->assertSee('class="fi-fo-field attachment-input"', escape: false)
        ->assertActionExists(TestAction::make('formats')->schemaComponent('image'));
});

it('leaves the label row empty when the field has no formats', function () {
    Livewire::test(AttachmentInputComponent::class, ['allowedFormats' => []])
        ->assertDontSee('at least')
        ->assertDontSee("mountAction('formats'", escape: false);
});

it('opens a table of every format from the hint action', function () {
    $test = Livewire::test(AttachmentInputComponent::class)
        ->mountAction(TestAction::make('formats')->schemaComponent('image'));

    $action = $test->instance()->getMountedAction();

    expect((string) $action->getModalDescription())
        ->toBe('Upload at least 200 × 100 px to cover every format without upscaling.');

    expect((string) $action->getModalContent()?->render())
        ->toContain('Format')
        ->toContain('Used for')
        ->toContain('Dimensions')
        ->toContain('Test Hero')
        ->toContain('Test format')
        ->toContain('100 × 100 px')
        ->toContain('Test Banner')
        ->toContain('Wide banner')
        ->toContain('200 × 50 px');
});

describe('openAttachmentsInNewTab', function () {
    beforeEach(function () {
        // getAttachments() keeps the order of the state with MySQL's FIELD(), which SQLite lacks.
        $pdo = DB::connection()->getPdo();
        $field = fn ($value, ...$list): int => in_array($value, $list) ? array_search($value, $list) + 1 : 0;

        method_exists($pdo, 'createFunction')
            ? $pdo->createFunction('FIELD', $field)
            : $pdo->sqliteCreateFunction('FIELD', $field);

        $this->attachment = createAttachment(['type' => 'image', 'extension' => 'jpg']);

        $this->renderInput = fn (array $parameters = []): string => Livewire::test(AttachmentInputComponent::class, $parameters)
            ->set('data.image', $this->attachment->id)
            ->html();

        // The thumbnail link, as opposed to the edit button which opens in a new tab too.
        $this->thumbnailLink = fn (string $url): string => '/<a\s+href="' . preg_quote(e($url), '/') . '"\s+target="_blank"\s+rel="noopener"/';
    });

    it('does not link the thumbnail by default', function () {
        $field = AttachmentInput::make('image');

        expect($field->shouldOpenAttachmentsInNewTab())->toBeFalse()
            ->and($field->getAttachmentUrl($this->attachment))->toBeNull();

        expect(($this->renderInput)())
            ->toContain($this->attachment->filename)
            ->not->toContain('href="' . e($this->attachment->url) . '"')
            ->not->toContain('rel="noopener"');
    });

    it('links the thumbnail to the original file', function () {
        expect(AttachmentInput::make('image')->openAttachmentsInNewTab()->getAttachmentUrl($this->attachment))
            ->toBe($this->attachment->url);

        expect(($this->renderInput)(['openAttachmentsInNewTab' => true]))
            ->toMatch(($this->thumbnailLink)($this->attachment->url));
    });

    it('links the thumbnail to the url of a closure', function () {
        $field = AttachmentInput::make('image')
            ->openAttachmentsInNewTab(url: fn (Attachment $attachment) => "https://example.com/original/{$attachment->id}");

        expect($field->getAttachmentUrl($this->attachment))
            ->toBe("https://example.com/original/{$this->attachment->id}");

        expect(($this->renderInput)(['openAttachmentsInNewTab' => true, 'customAttachmentUrl' => true]))
            ->toMatch(($this->thumbnailLink)("https://example.com/original/{$this->attachment->id}"))
            ->not->toContain('href="' . e($this->attachment->url) . '"');
    });

    it('opens the link in a new tab without access to the opener', function () {
        expect(($this->renderInput)(['openAttachmentsInNewTab' => true]))
            ->toMatch('/<a\s[^>]*target="_blank"[^>]*rel="noopener"[^>]*title="' . preg_quote($this->attachment->filename, '/') . '"/');
    });

    it('keeps the action buttons outside the link', function () {
        // The buttons follow the closed link and are stacked above it, so clicking them never follows it.
        expect(($this->renderInput)(['openAttachmentsInNewTab' => true]))
            ->toMatch('/<a\s+href="[^"]+"\s+target="_blank"\s+rel="noopener"[^>]*>[^<]*<span[^>]*>[^<]*<\/span>\s*<\/a>[\s\S]*?attachment__btn-block[\s\S]*?remove-attachment/');
    });

    it('accepts a closure as condition', function (bool $condition) {
        $field = AttachmentInput::make('image')->openAttachmentsInNewTab(fn (): bool => $condition);

        expect($field->getAttachmentUrl($this->attachment))
            ->toBe($condition ? $this->attachment->url : null);
    })->with([true, false]);
});
