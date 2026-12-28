<div x-data class="card mb-0">
    <div class="row justify-between">
        <h2>Import employees · {{ $company->code }}</h2>
        <button type="button" class="secondary" @click="$refs.csv.showModal()">Import CSV</button>
    </div>
    <dialog x-ref="csv" class="card m-auto w-full max-w-lg backdrop:bg-black/30">
        <h2>Import employees · {{ $company->code }}</h2>
        <p class="my-3">Upload a UTF-8 CSV with this header. Correct any invalid rows before the batch can be saved.</p>
        <code class="break-all">{{ implode(',',App\Services\DirectoryService::COLUMNS) }}</code>
        <form method="post" enctype="multipart/form-data" action="{{ route('employees.batch',$company->id) }}">
            @csrf
            <label class="my-3">Employee CSV · up to 2 MiB<input type="file" name="file" accept=".csv" required></label>
            <div class="row">
                <button class="btn">Import batch</button>
                <button class="secondary" type="button" @click="$refs.csv.close()">Cancel</button>
            </div>
        </form>
    </dialog>
</div>
