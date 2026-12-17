@if(in_array($document->type,['STPD','FPD']))
    <a class="secondary" href="{{ route('documents.download',$document->id) }}">Download {{ $document->type }} · {{ $document->type==='FPD'?'Excel':'Word' }}</a>
@endif
