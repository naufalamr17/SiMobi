<?php

namespace App\Http\Controllers;

use App\Services\DocumentService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** OUT-01 */
class DocumentController extends Controller
{
    public function __invoke(Request $request, int $document, DocumentService $service): BinaryFileResponse
    {
        return $service->download($request->user(), $document);
    }
}
