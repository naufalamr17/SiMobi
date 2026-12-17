<details class="card">
    <summary>Import employees</summary>
    <p class="my-3">Upload a UTF-8 CSV with this header. Correct any invalid rows before the batch can be saved.</p>
    <code>{{ implode(',',App\Services\DirectoryService::COLUMNS) }}</code>
    <form method="post" enctype="multipart/form-data" action="{{ route('employees.batch',$company->id) }}">
        @csrf
        <label class="my-3">Employee CSV · up to 2 MiB<input type="file" name="file" accept=".csv" required></label>
        <button class="btn">Import batch</button>
    </form>
</details>
