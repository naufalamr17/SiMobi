<label>
    {{ $label }} · Replace file
    <input type="hidden" name="{{ $inputName }}" value="{{ old($fieldName,$item['proof']??'') }}">
    <input type="file" accept=".pdf,.jpg,.jpeg,.png" @change="attach(@js(route('changes.upload',$source->id)),@js($item['id']),$event.target,$event.target.previousElementSibling)">
    <small>PDF, JPG or PNG up to 2 MiB. Leave blank to keep the existing file.</small>
</label>
