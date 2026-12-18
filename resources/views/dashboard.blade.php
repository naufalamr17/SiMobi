<x-app-layout>
    @if($overview)
        @include('travel-analytics',$overview)
    @endif
    <div class="dashboard-view">
        <header class="dashboard-heading">
            <div>
                <div class="dashboard-kicker">Travel desk</div>
                <h1>{{ $overview?'My work':'Dashboard' }}</h1>
            </div>
            <div class="dashboard-toolbar">
                <span class="dashboard-date">{{ now('Asia/Jakarta')->format('D, d M Y') }}</span>
                @if($canSubmit)
                    <a class="btn" href="{{ route('trips.index') }}">+ New request</a>
                @endif
            </div>
        </header>

        <div class="dashboard-layout">
            <div class="dashboard-column dashboard-column-primary">
                <section class="dashboard-section">
                    <div class="panel-heading">
                        <div>
                            <h2>Travel overview</h2>
                            <p>Your current workload and company activity.</p>
                        </div>
                        <span class="section-menu" aria-hidden="true">⋮</span>
                    </div>
                    <div class="summary-metrics">
                        <a class="summary-metric" href="{{ route('tasks.index') }}">
                            <span class="metric-label">My tasks</span>
                            <strong class="metric-value">{{ $tasks->total() }}</strong>
                            <span class="metric-note">Assigned to you</span>
                        </a>
                        <a class="summary-metric" href="{{ route('changes.review') }}">
                            <span class="metric-label">To review</span>
                            <strong class="metric-value">{{ $changes->count() }}</strong>
                            <span class="metric-note">Company updates</span>
                        </a>
                        <div class="summary-metric">
                            <span class="metric-label">Companies</span>
                            <strong class="metric-value">{{ $companies->count() }}</strong>
                            <span class="metric-note">Connected to you</span>
                        </div>
                    </div>
                </section>

                <section class="dashboard-section">
                    <div class="panel-heading">
                        <div>
                            <h2>Needs your attention</h2>
                            <p>Assignments waiting for your next step.</p>
                        </div>
                        <a href="{{ route('tasks.index') }}">View all</a>
                    </div>

                    @if($changes->count())
                        <a class="change-alert" href="{{ route('changes.review') }}">
                            <span class="list-icon" aria-hidden="true">↗</span>
                            <span class="list-content">
                                <span class="list-title">{{ $changes->count() }} data {{ Str::plural('change', $changes->count()) }} to review</span>
                                <span class="list-meta">Review company information updates</span>
                            </span>
                            <span class="list-trailing" aria-hidden="true">→</span>
                        </a>
                    @endif

                    <div class="dashboard-list">
                        @forelse($tasks->getCollection()->take(5) as $item)
                            <a class="dashboard-list-item" href="{{ route('tasks.show', $item->id) }}">
                                <span class="list-icon" aria-hidden="true">{{ $companies[$item->company_id]->code }}</span>
                                <span class="list-content">
                                    <span class="list-title">{{ $item->traveler }}</span>
                                    <span class="list-meta">{{ $item->type }} · {{ Str::headline($item->status) }}</span>
                                </span>
                                <span class="list-trailing">{{ $item->departure }}</span>
                            </a>
                        @empty
                            @if(!$changes->count())
                                <p class="empty-state">You have no open assignments.</p>
                            @endif
                        @endforelse
                    </div>
                </section>

                <section class="dashboard-section company-section">
                    <div class="panel-heading">
                        <div>
                            <h2>Your companies</h2>
                            <p>Organizations connected to your account.</p>
                        </div>
                    </div>
                    <div class="company-list">
                        @forelse($companies as $company)
                            <div class="company-list-item">
                                <span class="company-code">{{ $company->code }}</span>
                                <span class="list-content">
                                    <span class="list-title">{{ $company->legal_name }}</span>
                                    <span class="list-meta">{{ $company->home ?? 'Employee link pending' }} · {{ $company->timezone }}</span>
                                </span>
                                <span class="status-pill">{{ ucfirst($company->status) }}</span>
                            </div>
                        @empty
                            <p class="empty-state">Contact your administrator to link an employee record and company.</p>
                        @endforelse
                    </div>
                </section>
            </div>

            <aside class="dashboard-column dashboard-column-secondary">
                <section class="dashboard-section request-summary">
                    <div class="panel-heading">
                        <div>
                            <h2>My requests</h2>
                            <p>All saved and submitted travel requests.</p>
                        </div>
                        <a href="{{ route('trips.index') }}">View all</a>
                    </div>
                    <div class="request-total">
                        <strong>{{ $trips->total() }}</strong>
                        <span>Travel requests</span>
                    </div>
                    <div class="request-access">
                        <span class="availability-dot {{ $canSubmit ? 'is-available' : '' }}"></span>
                        <span>{{ $canSubmit ? 'New submissions are available' : 'Submission access is not available' }}</span>
                    </div>
                </section>

                <section class="dashboard-section">
                    <div class="panel-heading">
                        <div>
                            <h2>Recent requests</h2>
                            <p>Latest activity from your travel desk.</p>
                        </div>
                        <span class="section-menu" aria-hidden="true">⋮</span>
                    </div>
                    <div class="dashboard-list">
                        @forelse($trips->getCollection()->take(6) as $item)
                            @php($values = json_decode($item->payload, true))
                            <a class="dashboard-list-item request-list-item" href="{{ route('trips.show', $item->id) }}">
                                <span class="list-icon" aria-hidden="true">{{ $companies[$item->company_id]->code }}</span>
                                <span class="list-content">
                                    <span class="list-title">{{ is_string($values['destination'] ?? null) ? $values['destination'] : 'Trip #'.$item->id }}</span>
                                    <span class="list-meta">{{ Carbon\Carbon::parse($item->updated_at)->diffForHumans() }}</span>
                                </span>
                                <span class="status-pill">{{ ucfirst($item->status) }}</span>
                            </a>
                        @empty
                            <p class="empty-state">No saved drafts or submissions yet.</p>
                        @endforelse
                    </div>
                </section>
            </aside>
        </div>
    </div>
</x-app-layout>
