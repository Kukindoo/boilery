<?php

namespace App\Actions\Issues;

use App\Models\Issue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Spatie\LaravelPdf\Facades\Pdf;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GenerateIssuesPdf
{
    /** @param Collection<int, Issue> $issues */
    public function handle(Collection $issues, string $filename, string $title): StreamedResponse
    {
        $rows = $issues->loadMissing(['user', 'latestWork', 'latestQuote'])
            ->map($this->row(...))
            ->all();

        $content = Pdf::view('pdfs.issues-pdf', [
            'title' => $title,
            'generatedAt' => now('Europe/Prague')->format('d. m. Y H:i:s T'),
            'rows' => $rows,
        ])
            ->driver('dompdf')
            ->format('a4')
            ->landscape()
            ->generatePdfContent();

        return response()->streamDownload(static function () use ($content): void {
            echo $content;
        }, $filename, ['Content-Type' => 'application/pdf']);
    }

    /** @return array{name: ?string, phone: ?string, address: ?string, boiler: ?string, message: ?string, warranty: ?bool} */
    private function row(Issue $issue): array
    {
        $work = $issue->latestWork?->setRelation('issue', $issue);
        $quote = $issue->latestQuote?->setRelation('issue', $issue);

        if ($work !== null && Gate::denies('view', $work)) {
            $work = null;
        }

        if ($quote !== null && Gate::denies('view', $quote)) {
            $quote = null;
        }

        $customer = $work !== null ? $issue->user : null;

        return [
            'name' => $issue->user?->name,
            'phone' => filled($customer?->phone) ? $customer->phone : $quote?->phone,
            'address' => filled($customer?->address) ? $customer->address : $quote?->address,
            'boiler' => filled($work?->type_of_product) ? $work->type_of_product : $quote?->boiler_type,
            'message' => filled($work?->reported_problem) ? $work->reported_problem : $quote?->message,
            'warranty' => $work !== null ? $work->warranty_accepted : $quote?->under_warranty,
        ];
    }
}
