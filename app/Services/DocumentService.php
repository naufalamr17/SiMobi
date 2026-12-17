<?php

namespace App\Services;

use App\Models\User;
use App\Repositories\Directory;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpWord\Settings;
use PhpOffice\PhpWord\TemplateProcessor;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DocumentService
{
    public function __construct(private Workflow $workflow, private Directory $directory) {}

    public function download(User $user, int $id): BinaryFileResponse
    {
        ['company' => $company,'document' => $doc,'snapshot' => $snapshot,'history' => $history] = $this->workflow->detail($user, $id);
        abort_unless(in_array($doc->type, ['STPD', 'FPD'], true), 404);
        $extension = $doc->type === 'FPD' ? 'xlsx' : 'docx';
        $disk = Storage::disk('local');
        $version = $snapshot['rule'] ?? $doc->travel_rule_id;
        $approved = "templates/$company->code/$version/$doc->type.$extension";
        $decision = $history->last();
        $final = in_array($doc->status, ['approved', 'complete', 'replaced'], true) && $decision?->decision === 'approve' && $disk->exists($approved);
        $template = $final ? $approved : "templates/$company->code/draft/$doc->type.$extension";
        if (! $disk->exists($template)) {
            throw ValidationException::withMessages(['template' => 'Configure a private company template before printing.']);
        }
        $label = $final ? 'Approved' : 'DRAFT';
        $number = $label.' · '.json_decode($doc->numbers, true)[$doc->type];
        $trip = $snapshot['trip'] ?? json_decode($doc->payload, true);
        $person = $snapshot['person'];
        $signature = $final ? $decision->name : 'DRAFT';
        $signed = $final ? substr($decision->created_at, 0, 10) : '';
        $path = tempnam(sys_get_temp_dir(), 'simobi');
        try {
            if ($doc->type === 'STPD') {
                Settings::setOutputEscapingEnabled(true);
                $letter = new TemplateProcessor($disk->path($template));
                $letter->setValues([
                    'No' => $number, 'Name' => $person['name'], 'NIK' => $doc->nik ?? $person['type'], 'Position' => $person['position'] ?? $person['organization'] ?? '',
                    'Start' => $trip['start'], 'End' => $trip['end'], 'Destination' => $trip['destination'], 'Purpose' => $trip['purpose'],
                    'Region' => $snapshot['region'] ?? $company->code, 'Sign' => $signature, 'Date' => $signed, 'Year' => substr($trip['start'], 0, 4),
                ]);
                $letter->saveAs($path);
            } else {
                $book = IOFactory::load($disk->path($template));
                $sheet = $book->getActiveSheet();
                $costs = $person['costs'];
                $transport = implode(', ', array_filter([$person['transport'] ?? null, ...array_column($person['legs'], 'type')]));
                $cells = [
                    'A48' => $person['name'], 'B11' => $number, 'B12' => $signed, 'B16' => $person['name'], 'B18' => $doc->nik ?? $person['type'],
                    'B20' => $person['position'] ?? '', 'B22' => $person['organization'] ?? '', 'B24' => $trip['purpose'].' · '.$trip['destination'],
                    'B30' => $trip['start'].' – '.$trip['end'], 'B32' => $transport, 'B34' => $person['lodging'] ?? '',
                    'B36' => "Pocket {$costs['pocket']} · Meals {$costs['meals']} · Advance {$costs['advance']}",
                ];
                foreach ($cells as $cell => $value) {
                    $sheet->setCellValueExplicit($cell, $value, DataType::TYPE_STRING);
                }
                $sheet->setCellValueExplicit('B38', $doc->amount, DataType::TYPE_NUMERIC);
                $sheet->getHeaderFooter()->setOddFooter('&L'.$company->code.' &R'.str_replace('&', '&&', $signature));
                (new Xlsx($book))->save($path);
            }
            $this->directory->audit($company->id, $user, 'document.print', compact('id', 'number', 'version', 'label'));

            return response()->download($path, "$company->code-$doc->type-$id-$label.$extension")->deleteFileAfterSend();
        } catch (\Throwable $error) {
            if (is_file($path)) {
                unlink($path);
            }
            throw $error;
        }
    }
}
