<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\HandoverLog;
use App\Support\ExportFilename;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class HandoverReceiptController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(Request $request, HandoverLog $handoverLog): Response
    {
        $user = $request->user();

        if (! $user) {
            abort(401);
        }

        if (! $user->hasVerifiedEmail()) {
            return redirect()->route('verification.notice');
        }

        $isAuthorizedRecipient = $handoverLog->to_user_id !== null && $user->id === $handoverLog->to_user_id;

        if (! $user->hasAnyRole(['Admin', 'Property Custodian']) && ! $isAuthorizedRecipient) {
            abort(403);
        }

        $handoverLog->load([
            'asset:id,tag_code,product_id,position_id',
            'asset.product:id,name,sku',
            'fromUser:id,name,email',
            'toUser:id,name,email',
            'fromPosition:id,department_id,title,code',
            'toPosition:id,department_id,title,code',
            'fromPosition.department:id,name',
            'toPosition.department:id,name',
            'verifiedBy:id,name,email',
            'returnedBy:id,name,email',
        ]);

        if ($handoverLog->verified_at === null) {
            abort(403);
        }

        $emblemPath = public_path('Icons/prism-print.png');
        $emblemDataUri = is_file($emblemPath)
            ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($emblemPath))
            : null;

        $pdf = Pdf::setOption(['enable_font_subsetting' => true])
            ->loadView('inventory.handover_receipt', [
                'handover' => $handoverLog,
                'emblemDataUri' => $emblemDataUri,
            ])->setPaper('a4');

        $filename = ExportFilename::make(
            documentName: 'Handover Receipt',
            extension: 'pdf',
            timestamp: $handoverLog->verified_at,
            contextSegments: [
                'No-'.$handoverLog->id,
                $handoverLog->asset?->tag_code,
            ],
            includeTime: false,
        );

        $response = $pdf->download($filename);
        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }
}
