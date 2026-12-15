<!DOCTYPE html>
<html lang="{{ $mailLocale }}">
<body>
    <p>{{ __('mail.approval_reminder.greeting', ['name' => $recipientName], $mailLocale) }}</p>
    <p>{{ __('mail.approval_reminder.'.$milestone.'.body', [
        'title' => $approval->title,
        'project' => $approval->project?->name,
        'due_date' => $approval->due_date?->format('d/m/Y'),
        'agency' => $approval->agency?->name,
    ], $mailLocale) }}</p>
    <p><a href="{{ $portalUrl }}">{{ __('mail.approval_reminder.action', [], $mailLocale) }}</a></p>
    <p>— {{ $approval->agency?->name }} {{ __('mail.approval_reminder.signoff', [], $mailLocale) }}</p>
</body>
</html>
