@extends('admin.layout')

@section('title', 'My Activity Logs')

@section('content')
    <div class="profile-activity-page">
        <div class="profile-activity-heading">
            <div>
                <p class="profile-eyebrow">YOUR ACCOUNT</p>
                <h2>My Activity Logs</h2>
                <p>Only activity recorded for your signed-in account is shown here.</p>
            </div>
            <a class="profile-button profile-button-outline" href="{{ route('profile.settings') }}">Back to Profile Settings</a>
        </div>

        <form class="profile-log-filters" method="GET" action="{{ route('profile.activity-logs') }}">
            <label class="profile-log-search" for="activity-log-search">
                <span>Search activity</span>
                <input id="activity-log-search" name="search" type="search" value="{{ $filters['search'] ?? '' }}" placeholder="Search descriptions or activity type">
            </label>
            <label for="activity-log-category">
                <span>Activity category</span>
                <select id="activity-log-category" name="category">
                    <option value="">All categories</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category }}" @selected(($filters['category'] ?? '') === $category)>{{ $category }}</option>
                    @endforeach
                </select>
            </label>
            <label for="activity-log-from"><span>From</span><input id="activity-log-from" type="date" name="from" value="{{ $filters['from'] ?? '' }}"></label>
            <label for="activity-log-to"><span>To</span><input id="activity-log-to" type="date" name="to" value="{{ $filters['to'] ?? '' }}"></label>
            <div class="profile-log-filter-actions">
                <button class="profile-button profile-button-primary" type="submit">Apply Filters</button>
                <a class="profile-button profile-button-light" href="{{ route('profile.activity-logs') }}">Clear</a>
            </div>
        </form>

        <section class="profile-card profile-log-card" aria-label="Your recent activity">
            <div class="profile-log-card-heading">
                <div><h3>Activity History</h3><p>{{ $logs->total() }} {{ \Illuminate\Support\Str::plural('record', $logs->total()) }} · Latest first</p></div>
                <span class="profile-log-user"><x-user-avatar :user="auth()->user()" size="small" />{{ auth()->user()->name }}</span>
            </div>
            <div class="profile-log-table-wrap">
                <table class="profile-log-table">
                    <thead><tr><th>Activity</th><th>Category</th><th>Date &amp; Time</th><th>Related Event or Equipment</th></tr></thead>
                    <tbody>
                        @forelse ($logs as $log)
                            <tr>
                                <td><strong>{{ $log->description ?: $log->action }}</strong></td>
                                <td><span class="profile-log-category">{{ $log->action }}</span></td>
                                <td><time datetime="{{ $log->created_at->toIso8601String() }}">{{ $log->created_at->format('M j, Y') }}<small>{{ $log->created_at->format('g:i A') }}</small></time></td>
                                <td>{{ $log->related_label ?: '—' }}</td>
                            </tr>
                        @empty
                            <tr><td class="profile-log-empty" colspan="4">No activity matches your filters.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($logs->hasPages())
                <div class="profile-log-pagination">{{ $logs->links() }}</div>
            @endif
        </section>
    </div>
@endsection
