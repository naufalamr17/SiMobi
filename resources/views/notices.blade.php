<x-app-layout>
    <h1>Notifications</h1>
    <section class="card overflow-x-auto">
        <table>
            <thead><tr><th>Company</th><th>Notification</th><th>Time</th><th>Status</th><th>Action</th></tr></thead>
            <tbody>
                @forelse($entries as $entry)
                    <tr>
                        <td>{{ $entry->code }}</td>
                        <td>{{ $entry->event }}</td>
                        <td>{{ $entry->created_at }}</td>
                        <td>@if($entry->read_at)Read @else<span class="tag">Unread</span>@endif</td>
                        <td><form method="post" action="{{ route('notices.open',$entry->id) }}">@csrf
                            <button class="secondary">Open</button>
                        </form></td>
                    </tr>
                @empty
                    <tr><td colspan="5">No notifications yet.</td></tr>
                @endforelse
            </tbody>
        </table>
        {{ $entries->links() }}
    </section>
</x-app-layout>
