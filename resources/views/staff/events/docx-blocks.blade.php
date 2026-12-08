@foreach ($blocks as $block)
    @if ($block['type'] === 'paragraph')
        <p class="docx-paragraph {{ $block['list_item'] ? 'list-item' : '' }}" @if ($block['style'] !== '') style="{{ $block['style'] }}" @endif>
            @foreach ($block['parts'] as $part)
                @if ($part['type'] === 'text')
                    <span @if ($part['style'] !== '') style="{{ $part['style'] }}" @endif>{{ $part['text'] }}</span>
                @elseif ($part['type'] === 'image')
                    <img class="document-image" src="{{ $part['src'] }}" alt="{{ $part['alt'] }}" @if ($part['width'] !== null) style="width: {{ $part['width'] }}px" @endif>
                @elseif ($part['type'] === 'page-break')
                    <span class="docx-page-break" aria-hidden="true"></span>
                @endif
            @endforeach
        </p>
    @elseif ($block['type'] === 'table')
        <table class="document-table">
            <tbody>
                @foreach ($block['rows'] as $row)
                    <tr>
                        @foreach ($row as $cell)
                            <td>@include('staff.events.docx-blocks', ['blocks' => $cell])</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
@endforeach
