<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Api\PrintJobController as ApiPrintJobController;
use App\Http\Controllers\Controller;
use App\Models\PrintJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PrintJobController extends Controller
{
    /**
     * Web (Inertia) front for the server-side print queue. The API
     * controller owns the rules; this controller only adapts its JSON
     * responses to redirects, like BusinessController does for POS sales.
     */
    public function store(Request $request): RedirectResponse
    {
        /** @var JsonResponse $response */
        $response = app(ApiPrintJobController::class)->store($request);
        if ($response->getStatusCode() >= 400) {
            return back()->with('error', $response->getData(true)['message'] ?? 'Could not queue the receipt for printing.');
        }

        return back()->with('success', 'Receipt queued for printing.');
    }

    public function markPrinted(Request $request, PrintJob $printJob): RedirectResponse
    {
        /** @var JsonResponse $response */
        $response = app(ApiPrintJobController::class)->markPrinted($request, $printJob);
        if ($response->getStatusCode() >= 400) {
            return back()->with('error', 'Could not mark the receipt as printed.');
        }

        return back()->with('success', 'Receipt marked as printed.');
    }

    public function discard(Request $request, PrintJob $printJob): RedirectResponse
    {
        /** @var JsonResponse $response */
        $response = app(ApiPrintJobController::class)->discard($request, $printJob);
        if ($response->getStatusCode() >= 400) {
            return back()->with('error', 'Could not discard the print job.');
        }

        return back()->with('success', 'Print job discarded.');
    }
}
