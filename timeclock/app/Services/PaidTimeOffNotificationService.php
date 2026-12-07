<?php

declare(strict_types=1);

namespace App\Services;

final class PaidTimeOffNotificationService
{
    public function __construct(
        private Mailer $mailer,
        private TenantSettingsService $settings,
        private TenantTeamService $teams,
    ) {
    }

    public function notifyManagers(array $tenant, array $actor, array $request, string $reviewUrl, string $origin): void
    {
        $recipients = $this->teams->managerRecipientsForUser((int) $actor['tenant_id'], (int) $actor['id']);
        if ($recipients === []) {
            return;
        }

        $tenantSettings = array_merge($this->settings->defaults(), $this->settings->all((int) $actor['tenant_id']));
        $logoPath = (string) ($tenantSettings['app_login_logo'] ?? '/timeclock/public/assets/img/logo-lightbg.png');
        $logoUrl = absolute_url($origin, $logoPath);
        $safeTenantName = e((string) ($tenant['name'] ?? 'TimeClock'));
        $fullName = trim((string) ($actor['full_name'] ?? 'A user'));
        $safeName = e($fullName);
        $safeCategory = e(paid_time_off_category_label((string) ($request['category_key'] ?? 'pto')));
        $safeReason = nl2br(e(trim((string) ($request['reason'] ?? '')) !== '' ? (string) $request['reason'] : 'No reason provided.'), false);
        $safeReviewUrl = e($reviewUrl);
        $dateLabel = e(format_datetime((string) ($request['start_date'] ?? ''), 'M j, Y'));
        if ((string) ($request['end_date'] ?? '') !== (string) ($request['start_date'] ?? '')) {
            $dateLabel .= ' to ' . e(format_datetime((string) $request['end_date'], 'M j, Y'));
        }
        $startDate = new \DateTimeImmutable((string) ($request['start_date'] ?? 'now'));
        $endDate = new \DateTimeImmutable((string) ($request['end_date'] ?? $request['start_date'] ?? 'now'));
        $hoursLabel = e(number_format(max(1, $startDate->diff($endDate)->days + 1) * (float) ($request['hours_per_day'] ?? 0), 2) . ' hrs');

        $subject = $fullName . ' has submitted a Paid Time Off Request';
        $html = <<<HTML
<div style="background:#f5f7fb;padding:32px 16px;font-family:Arial,sans-serif;color:#1f2937;">
  <div style="max-width:640px;margin:0 auto;background:#ffffff;border:1px solid #d9e2ec;border-radius:16px;overflow:hidden;">
    <div style="padding:24px 24px 8px;text-align:center;background:#ffffff;">
      <img src="{$logoUrl}" alt="{$safeTenantName} logo" style="max-width:220px;max-height:88px;width:auto;height:auto;">
    </div>
    <div style="padding:8px 24px 24px;">
      <p style="margin:0 0 16px;font-size:16px;line-height:1.6;"><strong>{$safeName}</strong> has submitted a paid time off request.</p>
      <p style="margin:0 0 8px;font-size:14px;line-height:1.6;"><strong>Category:</strong> {$safeCategory}</p>
      <p style="margin:0 0 16px;font-size:14px;line-height:1.6;"><strong>Date(s):</strong> {$dateLabel}</p>
      <p style="margin:0 0 16px;font-size:14px;line-height:1.6;"><strong>Hours:</strong> {$hoursLabel}</p>
      <p style="margin:0 0 8px;font-size:14px;line-height:1.6;"><strong>Reason:</strong></p>
      <p style="margin:0 0 24px;font-size:14px;line-height:1.6;">{$safeReason}</p>
      <p style="margin:0 0 24px;">
        <a href="{$safeReviewUrl}" style="display:inline-block;background:#162949;color:#ffffff;text-decoration:none;padding:12px 18px;border-radius:8px;font-weight:600;">Approve or Deny Request</a>
      </p>
      <p style="margin:0;font-size:13px;line-height:1.6;color:#52606d;">If the button does not work, open this link: <a href="{$safeReviewUrl}" style="color:#162949;">{$safeReviewUrl}</a></p>
    </div>
  </div>
</div>
HTML;

        foreach ($recipients as $recipient) {
            $this->mailer->send((string) $recipient['email'], $subject, $html);
        }
    }

    public function notifyApprovedRequest(array $tenant, array $recipient, string $origin): void
    {
        $email = trim((string) ($recipient['email'] ?? ''));
        if ($email === '') {
            return;
        }

        $tenantSettings = array_merge($this->settings->defaults(), $this->settings->all((int) $tenant['id']));
        $logoPath = (string) ($tenantSettings['app_login_logo'] ?? '/timeclock/public/assets/img/logo-lightbg.png');
        $logoUrl = absolute_url($origin, $logoPath);
        $safeTenantName = e((string) ($tenant['name'] ?? 'TimeClock'));
        $safeName = e((string) ($recipient['full_name'] ?? 'Team member'));
        $safeCategory = e(paid_time_off_category_label((string) ($recipient['category_key'] ?? 'pto')));
        $dateLabel = e(format_datetime((string) $recipient['start_date'], 'M j, Y'));
        if ((string) ($recipient['end_date'] ?? '') !== (string) ($recipient['start_date'] ?? '')) {
            $dateLabel .= ' to ' . e(format_datetime((string) $recipient['end_date'], 'M j, Y'));
        }
        $startDate = new \DateTimeImmutable((string) ($recipient['start_date'] ?? 'now'));
        $endDate = new \DateTimeImmutable((string) ($recipient['end_date'] ?? $recipient['start_date'] ?? 'now'));
        $hoursLabel = e(number_format(max(1, $startDate->diff($endDate)->days + 1) * (float) ($recipient['hours_per_day'] ?? 0), 2) . ' hrs');

        $subject = 'Your Paid Time Off Request Was Approved';
        $html = <<<HTML
<div style="background:#f5f7fb;padding:32px 16px;font-family:Arial,sans-serif;color:#1f2937;">
  <div style="max-width:640px;margin:0 auto;background:#ffffff;border:1px solid #d9e2ec;border-radius:16px;overflow:hidden;">
    <div style="padding:24px 24px 8px;text-align:center;background:#ffffff;">
      <img src="{$logoUrl}" alt="{$safeTenantName} logo" style="max-width:220px;max-height:88px;width:auto;height:auto;">
    </div>
    <div style="padding:8px 24px 24px;">
      <p style="margin:0 0 16px;font-size:16px;line-height:1.6;">Hello {$safeName},</p>
      <p style="margin:0 0 16px;font-size:16px;line-height:1.6;">Your paid time off request has been approved.</p>
      <p style="margin:0;font-size:14px;line-height:1.6;"><strong>Category:</strong> {$safeCategory}</p>
      <p style="margin:8px 0 0;font-size:14px;line-height:1.6;"><strong>Date(s):</strong> {$dateLabel}</p>
      <p style="margin:8px 0 0;font-size:14px;line-height:1.6;"><strong>Hours:</strong> {$hoursLabel}</p>
    </div>
  </div>
</div>
HTML;

        $this->mailer->send($email, $subject, $html);
    }
}
