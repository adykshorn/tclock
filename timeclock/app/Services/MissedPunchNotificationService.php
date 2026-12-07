<?php

declare(strict_types=1);

namespace App\Services;

final class MissedPunchNotificationService
{
    public function __construct(
        private Mailer $mailer,
        private TenantSettingsService $settings,
        private TenantTeamService $teams,
    ) {
    }

    public function notifyManagers(array $tenant, array $actor, string $reason, string $reviewUrl, string $origin, ?int $teamId = null): void
    {
        $recipients = $teamId !== null && $teamId > 0
            ? $this->teams->managerRecipientsForTeam((int) $actor['tenant_id'], $teamId)
            : $this->teams->managerRecipientsForUser((int) $actor['tenant_id'], (int) $actor['id']);
        if ($recipients === []) {
            return;
        }

        $tenantSettings = array_merge($this->settings->defaults(), $this->settings->all((int) $actor['tenant_id']));
        $logoPath = (string) ($tenantSettings['app_login_logo'] ?? '/timeclock/public/assets/img/logo-lightbg.png');
        $logoUrl = absolute_url($origin, $logoPath);
        $fullName = trim((string) ($actor['full_name'] ?? 'A user'));
        $safeName = e($fullName);
        $safeReason = nl2br(e($reason !== '' ? $reason : 'No reason provided.'), false);
        $safeReviewUrl = e($reviewUrl);
        $safeTenantName = e((string) ($tenant['name'] ?? 'TimeClock'));
        $teamName = $teamId !== null && $teamId > 0
            ? (string) (($this->teams->find((int) $actor['tenant_id'], $teamId)['name'] ?? ''))
            : '';
        $safeTeamName = e($teamName);
        $teamHtml = $teamName !== ''
            ? '<p style="margin:0 0 8px;font-size:14px;line-height:1.6;"><strong>Team:</strong> ' . $safeTeamName . '</p>'
            : '';
        $subject = $fullName . ' has submitted a Missed Punch Request';

        $html = <<<HTML
<div style="background:#f5f7fb;padding:32px 16px;font-family:Arial,sans-serif;color:#1f2937;">
  <div style="max-width:640px;margin:0 auto;background:#ffffff;border:1px solid #d9e2ec;border-radius:16px;overflow:hidden;">
    <div style="padding:24px 24px 8px;text-align:center;background:#ffffff;">
      <img src="{$logoUrl}" alt="{$safeTenantName} logo" style="max-width:220px;max-height:88px;width:auto;height:auto;">
    </div>
    <div style="padding:8px 24px 24px;">
      <p style="margin:0 0 16px;font-size:16px;line-height:1.6;"><strong>{$safeName}</strong> has submitted a missed punch request.</p>
      {$teamHtml}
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
}
