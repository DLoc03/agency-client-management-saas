<!DOCTYPE html>
<html lang="{{ $mailLocale }}">
<body>
    <p>{{ __('mail.file_comment.greeting', ['name' => $recipientName], $mailLocale) }}</p>
    <p>{{ __('mail.file_comment.body', [
        'actor' => $comment->author?->name,
        'file' => $comment->file?->original_name,
        'version' => $comment->file?->version_number ?? 1,
        'project' => $comment->project?->name,
    ], $mailLocale) }}</p>
    <blockquote>{{ $comment->body }}</blockquote>
    <p><a href="{{ $portalUrl }}">{{ __('mail.file_comment.action', [], $mailLocale) }}</a></p>
    <p>— {{ $comment->agency?->name }} {{ __('mail.file_comment.signoff', [], $mailLocale) }}</p>
</body>
</html>
