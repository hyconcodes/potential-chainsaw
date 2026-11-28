<?php

namespace App\Livewire\Concerns;

use App\Enums\ReportReason;
use App\Services\ReportService;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * Shared report state and actions for pages that render member content.
 *
 * The sheet markup lives in `x-report-sheet`; it binds to these public props.
 */
trait HandlesReports
{
    public string $reportReason = '';

    public string $reportDetails = '';

    public ?string $reportType = null;

    public ?int $reportId = null;

    public function openReport(string $type, int $id): void
    {
        if (! in_array($type, ['user', 'post', 'comment', 'message'], true)) {
            return;
        }

        $this->reportType = $type;
        $this->reportId = $id;
        $this->reportReason = '';
        $this->reportDetails = '';
        $this->resetValidation(['reportReason', 'reportDetails']);

        $this->dispatch('close-sheet');
        $this->dispatch('open-sheet', name: 'report');
    }

    public function submitReport(): void
    {
        $this->validate([
            'reportReason' => ['required', Rule::enum(ReportReason::class)],
            'reportDetails' => ['nullable', 'string', 'max:500'],
        ], [
            'reportReason.required' => 'Choose a reason.',
        ]);

        if ($this->reportType === null || $this->reportId === null) {
            $this->dispatch('toast', message: 'Choose something to report.');

            return;
        }

        try {
            $report = app(ReportService::class)->submit(
                auth()->user(),
                $this->reportType,
                $this->reportId,
                ReportReason::from($this->reportReason),
                $this->reportDetails,
            );
        } catch (InvalidArgumentException $exception) {
            $this->addError('reportReason', $exception->getMessage());

            return;
        }

        $this->reset('reportReason', 'reportDetails', 'reportType', 'reportId');

        $this->dispatch('close-sheet');
        $this->dispatch(
            'toast',
            message: $report->wasRecentlyCreated
                ? 'Report sent. Thanks for keeping the campus safe.'
                : 'You already reported this. We are on it.',
        );
    }
}
