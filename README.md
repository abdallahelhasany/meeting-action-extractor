# Meeting Action Extractor

Paste or upload a meeting transcript and get back the action items (with owner and due date), the decisions, and the open questions. Every item keeps the line it came from and is shown beside it. Items are editable, edits are kept and marked, and the result exports to CSV and to a Markdown checklist.

Built with Laravel 13 and PHP 8.3. SQLite for the demo, MySQL-compatible migrations. The stylesheet is built with Vite, no CDN CSS.

## Which analyzer does the demo use?

Extraction sits behind the `App\Analysis\Contracts\TranscriptAnalyzer` interface. There are two implementations.

| Driver | Class | What it is |
|---|---|---|
| `local` (default, used by the demo and by every test) | `RuleBasedAnalyzer` | Deterministic, offline, no API key. **It is not a language model.** It is line-level cue patterns in English and Arabic, name detection from the participant list plus speaker labels, and an explicit date parser. |
| `http` | `HttpAnalyzer` | A real adapter for any OpenAI-compatible `/chat/completions` endpoint. Configured only by environment variables. It is never called unless you switch to it, and the test suite exercises it against a faked HTTP client, not a live service. |

The demo runs on `local`. To switch to a hosted model, set in `.env`:

```
EXTRACTOR_DRIVER=http
EXTRACTOR_HTTP_BASE_URL=https://your-endpoint.example/v1
EXTRACTOR_HTTP_API_KEY=...
EXTRACTOR_HTTP_MODEL=your-model-name
EXTRACTOR_HTTP_TIMEOUT=60
```

The HTTP adapter treats the model's reply as untrusted: it must be JSON, each item must cite a real transcript line, dates must be valid ISO dates, and owners and dates are only kept for action items. Bad items are dropped. A reply that is not JSON, an error status or a missing config makes the analysis fail with a clear message. The meeting and its transcript are still saved, marked "Analysis failed", and can be re-run.

### What the local analyzer does and does not do

- **Decision:** "we decided", "agreed", "let's go with", "the plan is", "قررنا", "اتفقنا", "هنستخدم" and similar. A decision that also names a person to do something ("we agreed Omar will send the deck") is an action.
- **Action with an owner:** a named person plus a commitment verb ("Omar will...", "Mona, can you...?", "Action: Omar - ..."), or a first-person commitment, which is owned by the speaker ("I'll...", "هبعت", "هعمل").
- **Action without an owner:** "we need to...", "someone should...", "لازم...". These stay **unassigned**. The analyzer never guesses an owner.
- **Open question:** a line ending in `?` or `؟`, or a statement like "not sure yet" or "مش عارفين". A question is dropped when a colleague answers it with a decision in the next two lines. "Can you send it?" followed by a bare "Sure" becomes an action for the person who agreed.
- **It misses things.** Anything phrased without one of its cues is not found, which is why items can be added by hand. It does not understand context across lines beyond the cases above.

Names come from the participant list and the speaker labels. A first name matches a full name when it is unambiguous ("Omar" matches "Omar Khaled"). Arabic letter variants are folded (أ إ آ to ا, ة to ه, ى to ي) so spelling differences still match.

## Date resolution

`RelativeDateParser` resolves phrases against the meeting date (not today). Weeks start on Monday. Examples with a meeting on Wednesday 2 December 2026:

| Phrase | Resolves to |
|---|---|
| by Friday / this Friday | Fri 4 Dec |
| by Tuesday (already passed this week) | Tue 8 Dec, never a past date |
| by Wednesday (same weekday) | Wed 9 Dec |
| next Friday | Fri 11 Dec (the Friday of next week) |
| tomorrow, بكرة | Thu 3 Dec |
| بعد بكرة, day after tomorrow | Fri 4 Dec |
| end of the week | Fri 4 Dec (next week's Friday if said on a weekend) |
| end of next week, next week, الأسبوع الجاي | Fri 11 Dec (a deadline, so the last working day of that week) |
| الخميس الجاي | Thu 3 Dec (the coming Thursday) |
| in 3 days, بعد يومين, كمان أسبوع | meeting date plus the offset |
| 18 December, 2026-12-18 | that date; a month and day already past rolls to next year |

The last working day is `EXTRACTOR_LAST_WORKDAY` (ISO weekday, default 5 for Friday). Arabic-Indic digits are understood. Text with no recognised phrase gives no date.

## Features

- Paste a transcript or upload `.txt`, `.md`, `.vtt` or `.srt` (UTF-8, 200 KB).
- Speaker labels: `Name: text`, `[10:02] Name: text`, `(10:02) Name: text`, `- Name: text`, `**Name:** text`. VTT cue numbers and time ranges are skipped. Line numbers always refer to the original text.
- Items beside their source lines, with the transcript alongside and referenced lines highlighted.
- Edit owner, due date and text. The first edit snapshots what was extracted ("Extracted as: ..."), and the item is badged **Edited**. Items you add are badged **Added by you**.
- Remove a false positive (soft delete, the transcript is untouched) and restore it from "Removed items".
- Re-run analysis replaces only untouched extracted items. Edited, added and removed items are never overwritten or brought back.
- Summary header: counts by kind, action items per owner (with Unassigned), nearest upcoming due date.
- CSV export (UTF-8 with BOM for Excel, formula-looking cells neutralised) and Markdown checklist export.
- Accounts: each user sees only their own meetings (policies on meetings and items).

## Run it

```bash
composer install
npm install && npm run build
cp .env.example .env && php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
php artisan serve
```

Sign in with `demo@example.com` / `password` (created by the seeder, along with an English and an Arabic sample meeting), or register.

## Tests

```bash
php artisan test
```

124 feature tests, all offline. They cover: relative dates including a weekday that already passed, month boundaries, Arabic phrases and Arabic-Indic digits; transcript parsing; the analyzer (clear assignment gets the right owner, an unattributed commitment stays unassigned, a decision is not an action, an open question is not an action, request questions, source lines, Arabic transcripts); the HTTP adapter against `Http::fake()` (payload, mapping, dropped items, bad JSON, error status, unconfigured, driver selection, failure keeps the transcript); the full web flow (paste, upload, validation, ownership, edit and edited-flag, remove and restore, manual items, re-run safety); the summary maths; and both exports.

## Layout

```
app/Analysis/        TranscriptAnalyzer interface, RuleBasedAnalyzer, HttpAnalyzer,
                     RelativeDateParser, TranscriptParser (no HTTP or database dependency in the parsers)
app/Actions/         CreateMeeting, AnalyzeMeeting, UpdateItem, AddManualItem
app/Services/        MeetingSummary, MeetingExporter
app/Policies/        MeetingPolicy, ExtractedItemPolicy
app/Http/Requests/   form requests for every write
config/extractor.php driver and HTTP settings
```

## Limits worth knowing

- The local analyzer is cue-based. It is predictable and testable, and it will miss tasks phrased in ways it has no cue for.
- Arabic support is cue-based too, tuned for Egyptian and Modern Standard Arabic phrasing.
- "Next week" is read as a deadline at the end of next week, not Monday.
- Transcripts are plain text. There is no audio transcription.

Abdallah Elhasany | عبدالله الحسني
