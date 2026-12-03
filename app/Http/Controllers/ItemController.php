<?php

namespace App\Http\Controllers;

use App\Actions\AddManualItem;
use App\Actions\UpdateItem;
use App\Http\Requests\StoreItemRequest;
use App\Http\Requests\UpdateItemRequest;
use App\Models\ExtractedItem;
use App\Models\Meeting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class ItemController extends Controller
{
    public function store(StoreItemRequest $request, Meeting $meeting, AddManualItem $add): RedirectResponse
    {
        $add->handle($meeting, $request->validated());

        return redirect()->route('meetings.show', $meeting)->with('status', 'Item added.');
    }

    public function update(UpdateItemRequest $request, ExtractedItem $item, UpdateItem $update): RedirectResponse
    {
        $update->handle($item, $request->validated());

        return redirect()->route('meetings.show', $item->meeting_id)->withFragment('item-'.$item->id)->with('status', 'Item updated.');
    }

    public function destroy(ExtractedItem $item): RedirectResponse
    {
        Gate::authorize('delete', $item);
        $item->delete();

        return redirect()->route('meetings.show', $item->meeting_id)->with('status', 'Item removed. The transcript is untouched.');
    }

    public function restore(ExtractedItem $item): RedirectResponse
    {
        Gate::authorize('restore', $item);
        $item->restore();

        return redirect()->route('meetings.show', $item->meeting_id)->withFragment('item-'.$item->id)->with('status', 'Item restored.');
    }
}
