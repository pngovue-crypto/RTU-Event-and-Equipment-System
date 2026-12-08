@extends('admin.layout')
@section('title', 'Administrative Settings')
@section('content')
<div class="page-heading"><div><h2>Administrative Settings</h2><p>Current application and session configuration.</p></div></div>
<section class="panel" style="padding:22px">
    <table class="data-table"><tbody>
        @foreach($settings as $label => $value)
            <tr><th>{{ $label }}</th><td>{{ $value }}</td></tr>
        @endforeach
    </tbody></table>
</section>
@endsection
