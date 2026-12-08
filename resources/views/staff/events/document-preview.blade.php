<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $filename }}</title>
    <style>
        :root { color-scheme: light; font-family: Arial, sans-serif; color: #26364b; background: #f5f7fa; }
        body { margin: 0; padding: 18px; }
        main { max-width: 980px; margin: 0 auto; padding: 18px; border: 1px solid #e4e9ef; border-radius: 10px; background: #eef1f5; }
        h1 { max-width: 940px; margin: 0 auto 12px; font-size: 14px; overflow-wrap: anywhere; }
        .document-page { box-sizing: border-box; width: min(100%, 816px); min-height: 1056px; margin: 0 auto; padding: 72px; overflow-wrap: anywhere; background: #fff; box-shadow: 0 2px 12px rgb(23 39 59 / 12%); }
        .document-page + .document-page { margin-top: 16px; }
        .document-header, .document-footer { color: #34445a; font-size: 12px; }
        .document-header { margin-bottom: 24px; }
        .document-footer { margin-top: 28px; }
        .docx-paragraph { min-height: 1em; margin: 0 0 9pt; line-height: 1.28; white-space: pre-wrap; overflow-wrap: anywhere; }
        .docx-paragraph.list-item::before { content: "•"; display: inline-block; width: 18px; margin-left: -18px; }
        .document-table { width: 100%; margin: 10pt 0; border-collapse: collapse; table-layout: auto; }
        .document-table td { min-width: 34px; padding: 5px 7px; border: 1px solid #7d8794; vertical-align: top; }
        .document-image { max-width: 100%; height: auto; object-fit: contain; vertical-align: middle; }
        .docx-page-break { display: block; height: 0; margin: 24px 0; border-top: 1px dashed #cbd4df; break-before: page; page-break-before: always; }
        @media (max-width: 700px) { body { padding: 8px; } main { padding: 8px; } .document-page { min-height: 0; padding: 24px; } }
        .notice { padding: 14px; border-radius: 8px; color: #76520d; background: #fff7db; }
    </style>
</head>
<body>
<main>
    <h1>{{ $filename }}</h1>
    @if ($message)
        <p class="notice">{{ $message }}</p>
    @else
        <article class="document-page">
            @if ($headerBlocks !== [])
                <header class="document-header">@include('staff.events.docx-blocks', ['blocks' => $headerBlocks])</header>
            @endif
            @include('staff.events.docx-blocks', ['blocks' => $documentBlocks])
            @if ($footerBlocks !== [])
                <footer class="document-footer">@include('staff.events.docx-blocks', ['blocks' => $footerBlocks])</footer>
            @endif
        </article>
    @endif
</main>
</body>
</html>
