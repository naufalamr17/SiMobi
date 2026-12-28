@php
    $editable = !array_diff(App\Policies\CompanyPolicy::PERMISSIONS, $company->permissions);
    $labels = App\Policies\CompanyPolicy::MENU;
@endphp
<form class="card" method="post" action="{{ route('staff.roles',$company->id) }}">
    @csrf @method('PUT')
    <input type="hidden" name="version" value="{{ hash('sha256',json_encode($matrix)) }}">
    <div class="row justify-between mb-4">
        <div>
            <h2>Menu access by role · {{ $company->code }}</h2>
            <p>Changes apply to everyone with this role in {{ $company->code }}. Administrators retain full access.</p>
        </div>
        @if($editable)<button class="btn">Save matrix</button>@endif
    </div>
    <div class="overflow-x-auto">
        <table class="min-w-[680px]">
            <thead><tr><th>Menu / action</th>
                @foreach($roles as $role=>$defaults)<th class="text-center">{{ $role }}</th>@endforeach
            </tr></thead>
            <tbody>
                @foreach($labels as $label=>$permission)
                    <tr>
                        <th scope="row" class="normal-case tracking-normal text-sm text-gray-800 bg-white">{{ $label }}</th>
                        @foreach($roles as $role=>$defaults)
                            <td class="text-center py-3">
                                <input type="checkbox" class="h-4 w-4 rounded border-gray-300 text-green-600 focus:ring-green-600 disabled:opacity-60"
                                    aria-label="{{ $role }} · {{ $label }}" name="grants[{{ $role }}][]" value="{{ $permission }}"
                                    @checked(in_array($permission,$matrix[$role],true))
                                    @disabled(!$editable || $role==='Administrator' || !in_array($permission,App\Policies\CompanyPolicy::EDITABLE,true))>
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</form>
