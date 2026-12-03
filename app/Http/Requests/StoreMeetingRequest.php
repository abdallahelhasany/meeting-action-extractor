<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class StoreMeetingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        $kb = (int) config('extractor.max_transcript_kb');

        return [
            'title' => ['required', 'string', 'max:150'],
            'meeting_date' => ['required', 'date_format:Y-m-d'],
            'participants' => ['nullable', 'string', 'max:600'],
            'transcript' => ['nullable', 'string', 'max:'.($kb * 1000)],
            'transcript_file' => ['nullable', 'file', 'extensions:txt,md,vtt,srt', 'max:'.$kb],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $text = $this->transcriptText();
            if ($text === null) {
                $validator->errors()->add('transcript', 'Paste a transcript or upload a text file.');
            } elseif (! mb_check_encoding($text, 'UTF-8')) {
                $validator->errors()->add('transcript_file', 'The file must be UTF-8 text.');
            } elseif (trim($text) === '') {
                $validator->errors()->add('transcript', 'The transcript is empty.');
            }
        }];
    }

    /** The pasted text, or the uploaded file's contents when no text was pasted. */
    public function transcriptText(): ?string
    {
        $pasted = (string) $this->input('transcript', '');
        if (trim($pasted) !== '') {
            return $pasted;
        }

        $file = $this->file('transcript_file');

        return $file === null ? null : (string) file_get_contents($file->getRealPath());
    }
}
