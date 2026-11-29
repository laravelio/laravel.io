<?php

namespace App\Http\Requests;

use App\Contracts\ReplyAble;
use App\Models\Thread;
use App\Models\User;
use App\Rules\HttpImageRule;
use App\Rules\InvalidMentionRule;

class CreateReplyRequest extends Request
{
    public function rules(): array
    {
        return [
            'body' => ['required', new HttpImageRule, new InvalidMentionRule],
            'replyable_id' => 'required',
            'replyable_type' => 'required|in:'.Thread::TABLE,
        ];
    }

    public function replyAble(): ReplyAble
    {
        $replyable = $this->findReplyAble($this->get('replyable_id'), $this->get('replyable_type'));

        abort_if(
            $replyable->isConversationOld(),
            403,
            'Last activity is too old',
        );

        abort_if(
            $replyable instanceof Thread
                && $replyable->isLocked()
                && ! $this->author()->isModerator()
                && ! $this->author()->isAdmin(),
            403,
            'This thread is locked',
        );

        return $replyable;
    }

    private function findReplyAble(int $id, string $type): ReplyAble
    {
        return match ($type) {
            Thread::TABLE => Thread::findOrFail($id),
            default => abort(404),
        };
    }

    public function author(): User
    {
        return $this->user();
    }

    public function body(): string
    {
        return $this->get('body');
    }
}
