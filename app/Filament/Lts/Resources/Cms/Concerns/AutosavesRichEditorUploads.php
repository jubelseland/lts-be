<?php

namespace App\Filament\Lts\Resources\Cms\Concerns;

use Filament\Forms\Components\RichEditor;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;

/**
 * An image added to a rich editor is only a temporary upload until the form is saved. A draft must point to
 * the stored file instead, otherwise the image breaks as soon as the page is left or the draft is published.
 */
trait AutosavesRichEditorUploads
{
    /** @var array<string, string> Stored path per temporary upload. */
    #[Locked]
    public array $storedRichEditorUploads = [];

    /**
     * The open editor keeps its temporary preview, so typing is never interrupted by an autosave.
     *
     * @return array<string, mixed>
     */
    protected function autosaveState(): array
    {
        $state = $this->data ?? [];

        foreach ($this->form->getFlatComponents(withHidden: true, withAbsoluteKeys: true) as $component) {
            if (! $component instanceof RichEditor) {
                continue;
            }

            $path = Str::after($component->getStatePath(), 'data.');
            $document = data_get($state, $path);

            if (is_array($document)) {
                data_set($state, $path, $this->withStoredUploads($document, $component));
            }
        }

        return $state;
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    private function withStoredUploads(array $node, RichEditor $editor): array
    {
        $id = $node['attrs']['id'] ?? null;

        if (($node['type'] ?? null) === 'image' && is_string($id) && $id !== '') {
            $upload = $editor->getUploadedFileAttachment($id);

            if ($upload !== null) {
                $node['attrs']['id'] = $editor->saveUploadedFileAttachment($upload);
                $node['attrs']['src'] = $editor->getFileAttachmentUrl($node['attrs']['id']);
            }
        }

        foreach (is_array($node['content'] ?? null) ? $node['content'] : [] as $key => $child) {
            if (is_array($child)) {
                $node['content'][$key] = $this->withStoredUploads($child, $editor);
            }
        }

        return $node;
    }
}
