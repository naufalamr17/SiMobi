<?php

namespace App\Http\Controllers;

use App\Http\Requests\TemplateRequest;
use App\Services\DocumentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** OUT-01 */
class DocumentController extends Controller
{
    public function release(TemplateRequest $request, string $company, string $version, DocumentService $service): RedirectResponse
    {
        $service->release($request->user(), $company, $version, $request->validated());

        return back()->with('notice', 'Approved templates locked to this rule version.');
    }

    public function __invoke(Request $request, string $document, DocumentService $service): BinaryFileResponse
    {
        return $service->download($request->user(), $document);
    }
}
