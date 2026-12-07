<div class="row justify-content-center">
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm">
            <div class="card-body p-4">
                <h1 class="h3 mb-4">Administrator settings</h1>
                <form method="post" action="/?action=save-tenant-settings" class="row g-3" enctype="multipart/form-data">
                    <div class="col-12">
                        <h2 class="h5 mb-1">Pay period</h2>
                        <p class="text-muted mb-0">Configure the pay-period cadence and the starting boundary used for payroll.</p>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Cadence</label>
                        <select name="pay_period_cadence" class="form-select">
                            <option value="weekly" <?= $settings['pay_period_cadence'] === 'weekly' ? 'selected' : '' ?>>Every week</option>
                            <option value="biweekly" <?= $settings['pay_period_cadence'] === 'biweekly' ? 'selected' : '' ?>>Every two weeks</option>
                            <option value="monthly" <?= $settings['pay_period_cadence'] === 'monthly' ? 'selected' : '' ?>>Every month</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Pay period start date/time</label>
                        <input type="datetime-local" name="pay_period_start_date" class="form-control" value="<?= e((new DateTimeImmutable($settings['pay_period_start_date']))->format('Y-m-d\TH:i')) ?>">
                    </div>
                    <div class="col-12">
                        <button class="btn btn-dark">Save pay period settings</button>
                    </div>
                    <div class="col-12"><hr class="my-2"></div>
                    <div class="col-12">
                        <h2 class="h5 mb-1">Paid time off</h2>
                        <p class="text-muted mb-0">Choose which PTO categories your organization uses, the default annual hours assigned to users, and the maximum unused hours that can roll into the next year.</p>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Paid hours per day</label>
                        <input type="number" step="0.25" min="0" name="paid_time_off_hours_per_day" class="form-control" value="<?= e($paidTimeOffSettings['hours_per_day']) ?>">
                        <div class="form-text">Used for PTO requests and manual PTO entries.</div>
                    </div>
                    <div class="col-md-6"></div>
                    <?php foreach ($paidTimeOffSettings['categories'] as $category): ?>
                        <div class="col-md-6">
                            <div class="border rounded-3 p-3 h-100">
                                <div class="form-check mb-2">
                                    <input
                                        type="checkbox"
                                        name="paid_time_off_enabled_categories[]"
                                        class="form-check-input"
                                        id="pto-<?= e($category['key']) ?>"
                                        value="<?= e($category['key']) ?>"
                                        <?= $category['enabled'] ? 'checked' : '' ?>
                                    >
                                    <label class="form-check-label fw-semibold" for="pto-<?= e($category['key']) ?>"><?= e($category['label']) ?></label>
                                </div>
                                <label class="form-label">Default yearly hours</label>
                                <input
                                    type="number"
                                    step="0.25"
                                    min="0"
                                    name="paid_time_off_default_hours[<?= e($category['key']) ?>]"
                                    class="form-control"
                                    value="<?= e($category['default_yearly_hours']) ?>"
                                >
                                <label class="form-label mt-3">Max rollover hours</label>
                                <input
                                    type="number"
                                    step="0.25"
                                    min="0"
                                    name="paid_time_off_rollover_max_hours[<?= e($category['key']) ?>]"
                                    class="form-control"
                                    value="<?= e($category['rollover_max_hours']) ?>"
                                >
                                <div class="form-text">Unused hours roll into the next year up to this cap.</div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    <div class="col-12">
                        <button class="btn btn-dark">Save paid time off settings</button>
                    </div>
                    <div class="col-12"><hr class="my-2"></div>
                    <div class="col-md-4">
                        <h2 class="h5 mb-1">Time zone</h2>
                        <p class="text-muted mb-0">Set the app timezone used for punches, reports, and on-screen timestamps.</p>
                    </div>
                    <div class="col-md-8"></div>
                    <div class="col-md-6">
                        <label class="form-label">Timezone</label>
                        <select name="app_timezone" class="form-select" data-searchable>
                            <?php foreach ($timezoneOptions as $timezone): ?>
                                <option value="<?= e($timezone) ?>" <?= $settings['app_timezone'] === $timezone ? 'selected' : '' ?>><?= e($timezone) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Time format</label>
                        <select name="time_format" class="form-select" data-time-format-select>
                            <option value="12" <?= ($settings['time_format'] ?? '12') === '12' ? 'selected' : '' ?>>12-hour (AM/PM)</option>
                            <option value="24" <?= ($settings['time_format'] ?? '12') === '24' ? 'selected' : '' ?>>24-hour</option>
                        </select>
                        <div class="form-text">Controls the live clocks and timestamp display across this tenant.</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Current date and time</label>
                        <div class="form-control bg-light" data-current-datetime><?= e(format_datetime_object(new DateTimeImmutable('now'), 'l, F j, Y g:i:s A T')) ?></div>
                        <div class="form-text">Shown using the currently selected app timezone.</div>
                    </div>
                    <div class="col-12">
                        <button class="btn btn-dark">Save time zone settings</button>
                    </div>
                    <div class="col-12"><hr class="my-2"></div>
                    <div class="col-12">
                        <h2 class="h5 mb-1">Branding</h2>
                        <p class="text-muted mb-0">Choose the header, button, clock card, and page background colors used throughout the app.</p>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Header color</label>
                        <div class="d-flex align-items-center gap-3">
                            <input type="color" class="form-control form-control-color flex-shrink-0" value="<?= e($settings['app_header_color']) ?>" data-color-picker data-color-target="app_header_color">
                            <input type="text" name="app_header_color" class="form-control" value="<?= e($settings['app_header_color']) ?>" pattern="^#[0-9a-fA-F]{6}$" placeholder="#162949" data-color-input>
                        </div>
                        <div class="form-text">Enter a full 6-digit hex color for an exact value.</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Button color</label>
                        <div class="d-flex align-items-center gap-3">
                            <input type="color" class="form-control form-control-color flex-shrink-0" value="<?= e($settings['app_button_color']) ?>" data-color-picker data-color-target="app_button_color">
                            <input type="text" name="app_button_color" class="form-control" value="<?= e($settings['app_button_color']) ?>" pattern="^#[0-9a-fA-F]{6}$" placeholder="#162949" data-color-input>
                        </div>
                        <div class="form-text">Used for the shared dark and outline button styles.</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Button text color</label>
                        <div class="d-flex align-items-center gap-3">
                            <input type="color" class="form-control form-control-color flex-shrink-0" value="<?= e($settings['app_button_text_color']) ?>" data-color-picker data-color-target="app_button_text_color">
                            <input type="text" name="app_button_text_color" class="form-control" value="<?= e($settings['app_button_text_color']) ?>" pattern="^#[0-9a-fA-F]{6}$" placeholder="#FFFFFF" data-color-input>
                        </div>
                        <div class="form-text">Used for text on filled buttons and hover states.</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Clock card color</label>
                        <div class="d-flex align-items-center gap-3">
                            <input type="color" class="form-control form-control-color flex-shrink-0" value="<?= e($settings['app_clock_card_color']) ?>" data-color-picker data-color-target="app_clock_card_color">
                            <input type="text" name="app_clock_card_color" class="form-control" value="<?= e($settings['app_clock_card_color']) ?>" pattern="^#[0-9a-fA-F]{6}$" placeholder="#162949" data-color-input>
                        </div>
                        <div class="form-text">Used for the current-time card on the punch screen and sign-in page.</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Background color</label>
                        <div class="d-flex align-items-center gap-3">
                            <input type="color" class="form-control form-control-color flex-shrink-0" value="<?= e($settings['app_background_color']) ?>" data-color-picker data-color-target="app_background_color">
                            <input type="text" name="app_background_color" class="form-control" value="<?= e($settings['app_background_color']) ?>" pattern="^#[0-9a-fA-F]{6}$" placeholder="#b3bdcc" data-color-input>
                        </div>
                        <div class="form-text">Enter a full 6-digit hex color for an exact value.</div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Header logo</label>
                        <input type="file" name="app_header_logo_upload" class="form-control" accept=".png,.jpg,.jpeg,.svg,.webp">
                        <div class="form-text">Used in the top navigation and dark header cards.</div>
                        <div class="mt-2 rounded-3 p-3 d-flex align-items-center justify-content-center" data-header-logo-preview style="background: <?= e($settings['app_header_color']) ?>;">
                            <img src="<?= e($settings['app_header_logo']) ?>" alt="Current header logo" class="brand-mark-dark">
                        </div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Login logo</label>
                        <input type="file" name="app_login_logo_upload" class="form-control" accept=".png,.jpg,.jpeg,.svg,.webp">
                        <div class="form-text">Used on the sign-in card.</div>
                        <div class="mt-2"><img src="<?= e($settings['app_login_logo']) ?>" alt="Current login logo" class="brand-mark"></div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Button preview</label>
                        <div class="d-flex flex-wrap gap-2 mt-2">
                            <button type="button" class="btn btn-dark">Filled button</button>
                            <button type="button" class="btn btn-outline-dark">Outline button</button>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Clock card preview</label>
                        <div class="clock-card rounded-4 p-3 mt-2">
                            <img src="<?= e($settings['app_header_logo']) ?>" alt="Current header logo" class="brand-mark-dark mb-3">
                            <div class="text-uppercase small text-white-50 mb-2">Current time</div>
                            <div class="h2 mb-0">12:00:00 PM</div>
                        </div>
                    </div>
                    <div class="col-12">
                        <button class="btn btn-dark">Save branding settings</button>
                    </div>
                    <div class="col-12"><hr class="my-2"></div>
                    <div class="col-12">
                        <h2 class="h5 mb-1">Access control</h2>
                        <p class="text-muted mb-0">Allow sign-in from private-network IPs automatically, then control which public IPs are allowed or blocked.</p>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Login screen user selector</label>
                        <select name="login_identifier_mode" class="form-select">
                            <option value="username" <?= ($settings['login_identifier_mode'] ?? 'username') === 'username' ? 'selected' : '' ?>>Use username field</option>
                            <option value="full_name_select" <?= ($settings['login_identifier_mode'] ?? 'username') === 'full_name_select' ? 'selected' : '' ?>>Use full-name dropdown</option>
                        </select>
                        <div class="form-text text-danger">
                            The full-name dropdown should only be used together with a restricted public IP allow-list or blocked access will be easier to bypass socially.
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="form-check">
                            <input type="checkbox" name="allow_all_public_ips" class="form-check-input" id="allow-all-public-ips" <?= $settings['allow_all_public_ips'] === '1' ? 'checked' : '' ?> data-allow-all-public-ips>
                            <label for="allow-all-public-ips" class="form-check-label">Allow all public IPs</label>
                        </div>
                        <div class="form-text">When enabled, the allow-list below is ignored, but blocked public IPs are still denied.</div>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Allowed public IPs</label>
                        <textarea name="login_allowed_public_ips" class="form-control" rows="4" placeholder="203.0.113.25&#10;198.51.100.0/24" data-allowed-public-ips <?= $settings['allow_all_public_ips'] === '1' ? 'disabled' : '' ?>><?= e($settings['login_allowed_public_ips']) ?></textarea>
                        <div class="form-text" data-allowed-public-ips-help>Enter one public IP or CIDR range per line. Private network IPs are allowed automatically.</div>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Blocked public IPs</label>
                        <textarea name="login_blocked_public_ips" class="form-control" rows="4" placeholder="198.51.100.18&#10;203.0.113.0/28"><?= e($settings['login_blocked_public_ips']) ?></textarea>
                        <div class="form-text">Enter one public IP or CIDR range per line to deny access from those addresses.</div>
                    </div>
                    <div class="col-12">
                        <button class="btn btn-dark">Save access control settings</button>
                    </div>
                    <div class="col-12"><hr class="my-2"></div>
                    <div class="col-12">
                        <h2 class="h5 mb-1">Permissions</h2>
                        <p class="text-muted mb-0">Control which user-management actions managers are allowed to perform.</p>
                    </div>
                    <div class="col-12">
                        <div class="form-check">
                            <input type="checkbox" name="allow_manager_user_delete" class="form-check-input" id="allow-manager-user-delete" <?= $settings['allow_manager_user_delete'] === '1' ? 'checked' : '' ?>>
                            <label for="allow-manager-user-delete" class="form-check-label">Allow managers to delete standard users</label>
                        </div>
                    </div>
                    <div class="col-12">
                        <button class="btn btn-dark">Save settings</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<script>
document.querySelectorAll('[data-color-picker]').forEach((picker) => {
    const targetName = picker.getAttribute('data-color-target');
    const textInput = document.querySelector(`input[name="${targetName}"]`);
    if (!textInput) {
        return;
    }

    const updateHeaderPreview = (value) => {
        if (targetName !== 'app_header_color') {
            return;
        }
        document.querySelectorAll('[data-header-logo-preview]').forEach((preview) => {
            preview.style.background = value;
        });
    };

    const updateButtonPreview = (value) => {
        if (targetName !== 'app_button_color') {
            return;
        }
        document.documentElement.style.setProperty('--app-button-color', value);
    };

    const updateButtonTextPreview = (value) => {
        if (targetName !== 'app_button_text_color') {
            return;
        }
        document.documentElement.style.setProperty('--app-button-text-color', value);
    };

    const updateClockCardPreview = (value) => {
        if (targetName !== 'app_clock_card_color') {
            return;
        }
        document.documentElement.style.setProperty('--app-clock-card-color', value);
    };

    picker.addEventListener('input', () => {
        textInput.value = picker.value.toUpperCase();
        updateHeaderPreview(picker.value);
        updateButtonPreview(picker.value);
        updateButtonTextPreview(picker.value);
        updateClockCardPreview(picker.value);
    });

    textInput.addEventListener('input', () => {
        const value = textInput.value.trim();
        if (/^#[0-9a-fA-F]{6}$/.test(value)) {
            picker.value = value;
            updateHeaderPreview(value);
            updateButtonPreview(value);
            updateButtonTextPreview(value);
            updateClockCardPreview(value);
        }
    });
});

const timezoneSelect = document.querySelector('select[name="app_timezone"]');
const timeFormatSelect = document.querySelector('[data-time-format-select]');
const currentDateTime = document.querySelector('[data-current-datetime]');
if (timezoneSelect && timeFormatSelect && currentDateTime) {
    const renderDateTime = () => {
        const timeFormat = timeFormatSelect.value === '24' ? '24' : '12';
        const options = {
            weekday: 'long',
            year: 'numeric',
            month: 'long',
            day: 'numeric',
            hour: 'numeric',
            minute: '2-digit',
            second: '2-digit',
            timeZoneName: 'short',
            timeZone: timezoneSelect.value,
            hour12: timeFormat === '12',
        };

        if (timeFormat === '24') {
            options.hourCycle = 'h23';
        }

        currentDateTime.textContent = new Intl.DateTimeFormat('en-US', options).format(new Date());
    };

    timezoneSelect.addEventListener('change', renderDateTime);
    timeFormatSelect.addEventListener('change', renderDateTime);
    renderDateTime();
}

const allowAllPublicIps = document.querySelector('[data-allow-all-public-ips]');
const allowedPublicIps = document.querySelector('[data-allowed-public-ips]');
const allowedPublicIpsHelp = document.querySelector('[data-allowed-public-ips-help]');
if (allowAllPublicIps && allowedPublicIps && allowedPublicIpsHelp) {
    const syncAllowedPublicIpsState = () => {
        const disabled = allowAllPublicIps.checked;
        allowedPublicIps.disabled = disabled;
        allowedPublicIpsHelp.textContent = disabled
            ? 'Ignored while "Allow all public IPs" is enabled.'
            : 'Enter one public IP or CIDR range per line. Private network IPs are allowed automatically.';
    };

    allowAllPublicIps.addEventListener('change', syncAllowedPublicIpsState);
    syncAllowedPublicIpsState();
}
</script>
