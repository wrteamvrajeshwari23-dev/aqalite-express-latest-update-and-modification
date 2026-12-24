<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * Scheduled report (panel:send-scheduled-reports): for each report of the schedule a small summary table in the body
 * and its rows as a CSV attachment, all in one e-mail.
 * $report is one built report or a list of them (ScheduledReportBuilder::build); $frequency is the schedule in words
 * ("Every 1 month on date 31"); 'daily' / 'weekly' are still understood.
 */
class ScheduledReportMail extends Mailable
{
    use Queueable, SerializesModels;

    /** @var array<int, array{title:string, range:string, summary:array, csv:string, filename:string, rows:int}> */
    public array $reports;

    public function __construct(array $report, public string $frequency, public string $fromAddress, public string $fromName)
    {
        $this->reports = isset($report['title']) ? [$report] : array_values($report);
    }

    public function build()
    {
        $first = $this->reports[0];
        $subject = (count($this->reports) === 1 ? $first['title'] : count($this->reports) . ' reports') . ' - ' . $first['range'];
        $mail = $this->from($this->fromAddress, $this->fromName)
            ->subject($subject)
            ->view('mail.scheduled_report', [
                'reports' => $this->reports,
                'report' => $first,
                'frequency' => $this->frequency,
                'preheader' => $subject,
                'type' => 'scheduled_report',
            ]);
        foreach ($this->reports as $report) {
            $mail->attachData($report['csv'], $report['filename'], ['mime' => 'text/csv']);
        }
        return $mail;
    }
}
