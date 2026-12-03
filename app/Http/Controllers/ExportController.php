<?php

namespace App\Http\Controllers;

use App\Models\Meeting;
use App\Services\MeetingExporter;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class ExportController extends Controller
{
    public function csv(Meeting $meeting, MeetingExporter $exporter): Response
    {
        Gate::authorize('view', $meeting);

        return response($exporter->csv($meeting), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$this->filename($meeting).'.csv"',
        ]);
    }

    public function markdown(Meeting $meeting, MeetingExporter $exporter): Response
    {
        Gate::authorize('view', $meeting);

        return response($exporter->markdown($meeting), 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$this->filename($meeting).'.md"',
        ]);
    }

    private function filename(Meeting $meeting): string
    {
        $slug = Str::slug($meeting->title) ?: 'meeting';

        return $slug.'-'.$meeting->meeting_date->toDateString();
    }
}
