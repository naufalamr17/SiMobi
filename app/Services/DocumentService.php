<?php

namespace App\Services;

use App\Models\User;
use App\Policies\CompanyPolicy;
use App\Repositories\Directory;
use App\Repositories\Rules;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpWord\Settings;
use PhpOffice\PhpWord\TemplateProcessor;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

class DocumentService
{
    public function __construct(private Workflow $workflow, private Directory $directory) {}

    private function validateOffice(string $path, string $type): void
    {
        $zip = new ZipArchive;
        $error = ValidationException::withMessages([$type => 'Use a valid Office template without macros, embedded objects or external links.']);
        if ($zip->open($path) !== true) {
            throw $error;
        }
        try {
            $bytes = 0;
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $info = $zip->statIndex($index);
                $bytes += $info['size'];
                if ($bytes > 40000000 || preg_match('~(^/|\.\./|vbaProject|embeddings/|externalLinks/)~i', $info['name'])) {
                    throw $error;
                }
                if (preg_match('/\.(rels|xml)$/i', $info['name']) && preg_match('/(<!DOCTYPE|<!ENTITY|TargetMode\s*=\s*["\x27]External)/i', $zip->getFromIndex($index))) {
                    throw $error;
                }
            }
            if ($zip->locateName($type === 'stpd' ? 'word/document.xml' : 'xl/workbook.xml') === false) {
                throw $error;
            }
        } finally {
            $zip->close();
        }
        try {
            if ($type === 'stpd') {
                $letter = new TemplateProcessor($path);
                if (array_diff(['No', 'Name', 'NIK', 'Position', 'Start', 'End', 'Destination', 'Purpose', 'Region', 'Sign', 'Date'], $letter->getVariables())) {
                    throw ValidationException::withMessages([$type => 'Check the traveler, travel dates, reference and signature placeholders.']);
                }
            } else {
                $book = IOFactory::load($path, 0, ['Xlsx']);
                if ($book->getActiveSheet()->getHighestRow() < 48) {
                    throw ValidationException::withMessages([$type => 'Choose an FPD worksheet with the complete payment and signature area.']);
                }
                $book->disconnectWorksheets();
            }
        } catch (ValidationException $validation) {
            throw $validation;
        } catch (\Throwable) {
            throw $error;
        }
    }

    public function release(User $user, string $id, string $version, array $data): void
    {
        $this->directory->transaction(function () use ($user, $id, $version, $data): void {
            $company = $this->directory->company($id);
            $policy = app(CompanyPolicy::class);
            $scope = $policy->require($user, $id, 'admin');
            abort_unless($policy->allows($scope, 'override') && in_array('*', $scope->branches, true), 403);
            $rules = app(Rules::class);
            $rule = $rules->versions($id)->firstWhere('id', $version);
            abort_unless($rule && $rule->published, 404);
            abort_if($rules->templates($id)->has($version), 409);
            $disk = Storage::disk('local');
            $record = ['travel_rule_id' => $version, 'user_id' => $user->id, 'reference' => $data['reference']];
            foreach (['stpd', 'fpd'] as $type) {
                $this->validateOffice($data[$type]->getRealPath(), $type);
            }
            foreach (['stpd' => 'docx', 'fpd' => 'xlsx'] as $type => $extension) {
                $hash = hash_file('sha256', $data[$type]->getRealPath());
                $path = $data[$type]->storeAs("templates/$company->code/$version", "$hash.$extension", 'local');
                abort_unless($path && hash_equals($hash, hash_file('sha256', $disk->path($path))), 503);
                $record[$type.'_hash'] = $hash;
            }
            $this->directory->save('document_templates', $record);
            $this->directory->audit($id, $user, 'templates.released', $record);
        });
    }

    public function download(User $user, string $id): BinaryFileResponse
    {
        ['company' => $company,'document' => $doc,'snapshot' => $snapshot,'history' => $history] = $this->workflow->detail($user, $id);
        abort_unless(in_array($doc->type, ['STPD', 'FPD'], true), 404);
        $extension = $doc->type === 'FPD' ? 'xlsx' : 'docx';
        $disk = Storage::disk('local');
        $version = $snapshot['rule'] ?? $doc->travel_rule_id;
        $release = app(Rules::class)->templates($company->id)->get($version);
        $field = strtolower($doc->type).'_hash';
        $hash = $release?->$field;
        $approved = "templates/$company->code/$version/$hash.$extension";
        if ($release?->old_version && $release->legacy_id && ! $disk->exists($approved)) {
            $approved = "templates/$company->code/$release->old_version/$hash.$extension";
        }
        if ($release && (! $disk->exists($approved) || ! hash_equals($hash, hash_file('sha256', $disk->path($approved))))) {
            throw ValidationException::withMessages(['template' => 'Approved template verification failed. Contact the company administrator.']);
        }
        $decision = $history->last();
        $final = in_array($doc->status, ['approved', 'complete', 'replaced'], true) && in_array($decision?->decision, ['approve', 'approve_final'], true) && $release !== null;
        $template = $final ? $approved : "templates/$company->code/draft/$doc->type.$extension";
        if (! $disk->exists($template)) {
            throw ValidationException::withMessages(['template' => 'Configure a private company template before printing.']);
        }
        $label = $final ? 'Approved' : 'DRAFT';
        $numbers = json_decode($doc->numbers, true);
        $number = ($final ? '' : 'DRAFT · ').$numbers[$doc->type];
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
                    'B20' => $person['position'] ?? '', 'B22' => $person['organization'] ?? '', 'B24' => $trip['purpose'].' · '.$trip['destination'].(isset($numbers['STPD']) ? ' · '.$numbers['STPD'] : ''),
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
            $this->directory->audit($company->id, $user, 'document.print', compact('id', 'number', 'version', 'label', 'hash'));

            return response()->download($path, "$company->code-$doc->type-$id-$label.$extension")->deleteFileAfterSend();
        } catch (\Throwable $error) {
            if (is_file($path)) {
                unlink($path);
            }
            throw $error;
        }
    }
}
