{{-- Header and footer of every page. CSS cannot carry the current title into
     a page margin, so each section has its own set of named pages, one per
     page format, that differ only in the title they print.
     $title, $date: of the document. $sections: DocumentPdfBuilder::printSections(). --}}
@php($css = \App\Support\CssString::quote(...))
@php($formats = [
    '' => ['A4 portrait', '15mm 14mm 9mm'],
    '-land' => ['A4 landscape', '12mm 10mm 8mm'],
    '-photo' => ['A4 portrait', '15mm 12mm 9mm'],
])
<style>
    @page {
        size: A4 portrait;
        margin: 15mm 14mm 9mm;
        @top-left { content: {!! $css($title) !!}; width: 80%; text-align: left; vertical-align: middle; white-space: pre-line; font: 8pt/1.3 'DejaVu Sans', Arial, sans-serif; color: #6b7280; }
        @top-right { content: {!! $css($date) !!}; width: 20%; text-align: right; vertical-align: middle; font: 8pt/1.3 'DejaVu Sans', Arial, sans-serif; color: #6b7280; }
        @bottom-right { content: {!! $css(__('exports.page').' ') !!} counter(page) " / " counter(pages); text-align: right; vertical-align: middle; font: 8pt/1.3 'DejaVu Sans', Arial, sans-serif; color: #6b7280; }
    }
    @foreach ($sections as $section)
        @foreach ($formats as $suffix => [$size, $margin])
            @page {{ $section['key'].$suffix }} { size: {{ $size }}; margin: {{ $margin }}; @top-left { content: {!! $css($title."\n".$section['title']) !!}; } }
        @endforeach
        .pg-{{ $section['key'] }} { page: {{ $section['key'] }}; }
        .pg-{{ $section['key'] }} .page-land { page: {{ $section['key'] }}-land; }
        .pg-{{ $section['key'] }} .page-photo { page: {{ $section['key'] }}-photo; }
    @endforeach
</style>
