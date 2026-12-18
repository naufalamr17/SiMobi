<x-app-layout>
    <x-slot:action>
        @if($overview)
            <a class="secondary" href="{{ route('reports.index', [$overview['scope']->id, 'period' => $overview['period']]) }}">View report</a>
        @elseif($canSubmit)
            <a class="secondary" href="{{ route('trips.index') }}">New request</a>
        @else
            <a class="secondary" href="{{ route('tasks.index') }}">View tasks</a>
        @endif
    </x-slot:action>
    <h1 class="sr-only">Dashboard</h1>
    <div class="dashboard-content" x-data="dashboardLayout('{{ auth()->id() }}')" :class="{'work-first': workFirst}">
        @if($overview)
            @include('travel-analytics', $overview)
        @endif

        <div class="dashboard-layout" id="my-work">
            <div class="work-overview">
                <section class="analytics-panel">
                    <div class="analytics-heading">
                        <h2>My work</h2>
                        <small>{{ now('Asia/Jakarta')->format('D, d M Y') }}</small>
                    </div>
                    <div class="analytics-metrics">
                        <div>
                            <a href="{{ route('tasks.index') }}">
                                <span>My tasks</span><b>{{ $tasks->total() }}</b>
                                <small>Assigned to me</small>
                            </a>
                        </div>
                        <div>
                            <a href="{{ route('changes.review') }}">
                                <span>To review</span><b>{{ $changes->count() }}</b>
                                <small>Data changes</small>
                            </a>
                        </div>
                        <div>
                            <a href="{{ route('trips.index') }}">
                                <span>My requests</span><b>{{ $trips->total() }}</b>
                                <small>All requests</small>
                            </a>
                        </div>
                    </div>
                </section>

                <section class="analytics-panel company-section">
                    <div class="analytics-heading">
                        <h2>Your companies</h2>
                        <small>{{ $companies->count() }} linked</small>
                    </div>
                    @forelse($companies as $company)
                        <div class="company-list-item">
                            <span class="company-code">{{ $company->code }}</span>
                            <div class="min-w-0 flex-1 break-words">
                                {{ $company->legal_name }}
                                <small>{{ $company->home ?? 'Employee link pending' }} · {{ $company->timezone }}</small>
                            </div>
                            <span class="status-pill">{{ ucfirst($company->status) }}</span>
                        </div>
                    @empty
                        <p>Contact your administrator to link an employee record and company.</p>
                    @endforelse
                </section>
            </div>

            <div class="min-w-0">
                <section class="analytics-panel">
                    <div class="analytics-heading">
                        <h2>Needs your attention</h2>
                        <a href="{{ route('tasks.index') }}">All tasks ↗</a>
                    </div>
                    @if($changes->count())
                        <a class="block mb-3 underline" href="{{ route('changes.review') }}">
                            {{ $changes->count() }} data {{ Str::plural('change', $changes->count()) }} to review
                        </a>
                    @endif
                    @if($tasks->count())
                        <div class="analytics-table">
                            <table>
                                <thead><tr><th>Traveler</th><th>Record</th><th>Departure</th><th>Status</th></tr></thead>
                                <tbody>
                                    @foreach($tasks->getCollection()->take(5) as $item)
                                        <tr>
                                            <td>
                                                <a href="{{ route('tasks.show', $item->id) }}">
                                                    <span class="company-code">{{ $companies[$item->company_id]->code }}</span>
                                                    {{ $item->traveler }}
                                                </a>
                                            </td>
                                            <td>{{ $item->type }}</td>
                                            <td>{{ $item->departure }}</td>
                                            <td><a href="{{ route('tasks.show', $item->id) }}">{{ Str::headline($item->status) }} ↗</a></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @elseif(!$changes->count())
                        <p>You have no open assignments.</p>
                    @endif
                </section>

                <section class="analytics-panel">
                    <div class="analytics-heading">
                        <h2>Recent requests</h2>
                        <a href="{{ route('trips.index') }}">{{ $canSubmit && $overview ? '+ New request' : 'All requests ↗' }}</a>
                    </div>
                    @if($trips->count())
                        <div class="analytics-table">
                            <table>
                                <thead><tr><th>Destination</th><th>Last update</th><th>Status</th></tr></thead>
                                <tbody>
                                    @foreach($trips->getCollection()->take(6) as $item)
                                        @php($values = json_decode($item->payload, true))
                                        <tr>
                                            <td>
                                                <a href="{{ route('trips.show', $item->id) }}">
                                                    <span class="company-code">{{ $companies[$item->company_id]->code }}</span>
                                                    {{ is_string($values['destination'] ?? null) ? $values['destination'] : ($item->reason ?? 'Travel request') }}
                                                </a>
                                            </td>
                                            <td>{{ Carbon\Carbon::parse($item->updated_at)->diffForHumans() }}</td>
                                            <td><span class="status-pill">{{ ucfirst($item->status) }}</span></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @else
                        <p>{{ $canSubmit ? 'No saved drafts or submissions yet.' : 'Submission access is not available.' }}</p>
                    @endif
                </section>
            </div>
        </div>
    </div>
</x-app-layout>
