@php
    $line = $item->source_line ? $linesByNumber->get($item->source_line) : null;
    $isAction = $item->kind === \App\Enums\ItemKind::Action;
@endphp
<article class="item" id="item-{{ $item->id }}">
    <p class="item-text" dir="auto">{{ $item->text }}</p>

    <div class="item-meta">
        @if ($isAction)
            @if ($item->owner)
                <span class="badge badge-brand">Owner: <span dir="auto">{{ $item->owner }}</span></span>
            @else
                <span class="badge badge-warn">Unassigned</span>
            @endif
            @if ($item->due_date)
                <span class="badge badge-mist">Due {{ $item->due_date->format('D, j M Y') }}@if ($item->due_phrase) <span class="meta">from "<span dir="auto">{{ $item->due_phrase }}</span>"</span>@endif</span>
            @else
                <span class="badge">No due date</span>
            @endif
        @endif
        @if ($item->isManual())
            <span class="badge badge-ok">Added by you</span>
        @elseif ($item->is_edited)
            <span class="badge badge-warn">Edited</span>
        @else
            <span class="badge">Extracted @if ($item->confidence !== null)<span class="meta">{{ $item->confidence }}%</span>@endif</span>
        @endif
    </div>

    @if ($line)
        <a class="source" href="#line-{{ $line->number }}">
            <span class="ln">Line {{ $line->number }}</span>
            @if ($line->speaker)<span class="who" dir="auto">{{ $line->speaker }}:</span>@endif
            <span dir="auto">{{ $line->text }}</span>
        </a>
    @elseif ($item->source_line === null)
        <div class="meta">No source line (added by hand).</div>
    @endif

    @if ($item->is_edited && $item->original)
        <div class="was">
            Extracted as:
            @if ($item->original['text'] !== $item->text)<s dir="auto">{{ $item->original['text'] }}</s>@endif
            @if ($isAction)
                owner <s dir="auto">{{ $item->original['owner'] ?? 'unassigned' }}</s>,
                due <s>{{ $item->original['due_date'] ?? 'none' }}</s>
            @endif
        </div>
    @endif

    <div class="item-tools">
        <details>
            <summary>Edit</summary>
            <form class="edit-form" method="post" action="{{ route('items.update', $item) }}">
                @csrf
                @method('PATCH')
                <div class="field">
                    <label for="text-{{ $item->id }}">Text</label>
                    <textarea id="text-{{ $item->id }}" name="text" dir="auto" style="min-height:70px" required>{{ $item->text }}</textarea>
                </div>
                @if ($isAction)
                    <div class="grid-2">
                        <div class="field">
                            <label for="owner-{{ $item->id }}">Owner</label>
                            <input id="owner-{{ $item->id }}" type="text" name="owner" list="people" value="{{ $item->owner }}" placeholder="Unassigned">
                        </div>
                        <div class="field">
                            <label for="due-{{ $item->id }}">Due date</label>
                            <input id="due-{{ $item->id }}" type="date" name="due_date" value="{{ $item->due_date?->toDateString() }}">
                        </div>
                    </div>
                @endif
                <button class="btn btn-sm" type="submit">Save changes</button>
            </form>
        </details>
        <form method="post" action="{{ route('items.destroy', $item) }}">
            @csrf
            @method('DELETE')
            <button class="btn btn-quiet btn-danger btn-sm" type="submit">Remove</button>
        </form>
    </div>
</article>
