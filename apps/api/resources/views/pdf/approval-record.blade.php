<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
<meta charset="utf-8">
<title>{{ __('pdf.title', [], $locale) }} #{{ $approval->id }}</title>
<style>
    body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #1a1a1a; margin: 24px; }
    .head { border-bottom: 3px solid {{ $brand }}; padding-bottom: 10px; margin-bottom: 14px; }
    .head table { width: 100%; border-collapse: collapse; }
    .head td { vertical-align: middle; padding: 0; }
    .logo { max-height: 48px; max-width: 160px; }
    .agency { font-size: 16px; font-weight: bold; }
    h1 { font-size: 20px; margin: 0 0 2px 0; }
    h2 { font-size: 13px; margin: 18px 0 6px 0; }
    .muted { color: #666; }
    table.fields { width: 100%; border-collapse: collapse; margin-top: 6px; }
    table.fields th, table.fields td { border: 1px solid #ccc; padding: 6px 8px; text-align: left; vertical-align: top; }
    table.fields th { background: #f2f2f2; width: 32%; font-weight: bold; }
    .decision { margin-top: 14px; padding: 10px 12px; color: {{ $brandInk }}; background: {{ $brand }}; }
    .decision .label { font-size: 11px; text-transform: uppercase; }
    .decision .value { font-size: 17px; font-weight: bold; }
    .comment { border: 1px solid #ccc; padding: 8px 10px; margin-top: 6px; white-space: pre-wrap; }
    .footer { margin-top: 22px; border-top: 1px solid #ccc; padding-top: 8px; color: #666; font-size: 11px; }
</style>
</head>
<body>
<div class="head">
    <table>
        <tr>
            <td>
                <div class="agency">{{ $approval->agency?->name }}</div>
                <h1>{{ __('pdf.title', [], $locale) }}</h1>
                <div class="muted">
                    {{ __('pdf.record_number', ['id' => $approval->id], $locale) }}<br>
                    {{ __('pdf.generated_at', ['date' => $formatDateTime($generatedAt), 'timezone' => $timezone], $locale) }}
                </div>
            </td>
            @if ($logo)
                <td style="text-align: right;"><img class="logo" src="{{ $logo }}" alt=""></td>
            @endif
        </tr>
    </table>
</div>

<table class="fields">
    <tr>
        <th>{{ __('pdf.project', [], $locale) }}</th>
        <td>{{ $approval->project?->name }}</td>
    </tr>
    @if ($approval->project?->client)
        <tr>
            <th>{{ __('pdf.client', [], $locale) }}</th>
            <td>{{ $approval->project->client->name }}</td>
        </tr>
    @endif
    <tr>
        <th>{{ __('pdf.approval', [], $locale) }}</th>
        <td>{{ $approval->title }}</td>
    </tr>
    @if ($approval->description)
        <tr>
            <th>{{ __('pdf.description', [], $locale) }}</th>
            <td>{{ $approval->description }}</td>
        </tr>
    @endif
    @if ($approval->file)
        <tr>
            <th>{{ __('pdf.attached_file', [], $locale) }}</th>
            <td>{{ $approval->file->original_name }} ({{ __('pdf.file_version', ['version' => $approval->file->version_number], $locale) }})</td>
        </tr>
    @endif
    @if ($approval->milestone)
        <tr>
            <th>{{ __('pdf.milestone', [], $locale) }}</th>
            <td>{{ $approval->milestone->name }}</td>
        </tr>
    @endif
    <tr>
        <th>{{ __('pdf.requested_by', [], $locale) }}</th>
        <td>{{ $approval->creator?->name }}</td>
    </tr>
    <tr>
        <th>{{ __('pdf.requested_at', [], $locale) }}</th>
        <td>{{ $formatDateTime($approval->created_at) }} ({{ $timezone }})</td>
    </tr>
    @if ($approval->due_date)
        <tr>
            <th>{{ __('pdf.due_date', [], $locale) }}</th>
            <td>{{ $formatDate($approval->due_date) }}</td>
        </tr>
    @endif
</table>

<div class="decision">
    <div class="label">{{ __('pdf.decision', [], $locale) }}</div>
    <div class="value">{{ __('pdf.'.$approval->status, [], $locale) }}</div>
</div>

<table class="fields">
    <tr>
        <th>{{ __('pdf.responded_by', [], $locale) }}</th>
        <td>{{ $approval->responder?->name }}</td>
    </tr>
    <tr>
        <th>{{ __('pdf.responded_at', [], $locale) }}</th>
        <td>{{ $formatDateTime($approval->responded_at) }} ({{ $timezone }})</td>
    </tr>
</table>

<h2>{{ __('pdf.response_comment', [], $locale) }}</h2>
<div class="comment">{{ $approval->response_comment ?: __('pdf.no_comment', [], $locale) }}</div>

<div class="footer">{{ __('pdf.footer', [], $locale) }}</div>
</body>
</html>
