<?php

namespace App\Livewire;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Str;
use Livewire\Component;

class Editor extends Component
{
    public $label;

    public $placeholder = 'Write a reply...';

    public $body;

    public $hasButton = false;

    public $buttonType = 'submit';

    public $buttonLabel = 'Submit';

    public $buttonIcon;

    public $cancelLink = null;

    public $cancelAction = null;

    public $hasMentions = false;

    public $hasShadow = true;

    public $users = [];

    public $participants = [];

    public function mount(?EloquentCollection $participants = null)
    {
        $this->participants = $participants
            ? $participants->map(fn (User $user) => $user->only(['id', 'name', 'username']))->toArray()
            : [];
    }

    public function render()
    {
        $this->body = old('body', $this->body);

        return view('livewire.editor');
    }

    public function getUsers($query): array
    {
        if (! $this->hasMentions) {
            return [];
        }

        if (! $query) {
            return $this->users = $this->participants;
        }

        $query = Str::after($query, '@');
        $users = User::where('username', 'like', "{$query}%")->take(5)->get(['id', 'name', 'username']);

        if (count($this->participants) > 0) {
            $users = collect($this->participants)->filter(function ($participant) use ($query) {
                return Str::startsWith($participant['username'], $query);
            })
                ->merge($users)
                ->unique('id');
        }

        return $this->users = $users->toArray();
    }

    public function getPreviewProperty(): string
    {
        return md_to_html($this->body ?: '');
    }

    public function preview(): void
    {
        $this->dispatch('previewRequested');
    }
}
