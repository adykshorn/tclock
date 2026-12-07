<div class="row justify-content-center">
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm">
            <div class="card-body p-4 p-md-5">
                <h1 class="h3 mb-3">Access restricted</h1>
                <p class="mb-3">Logins are not allowed from your IP address.</p>
                <p class="text-muted mb-0">
                    Your IP: <strong><?= e($requestIp ?: 'Unavailable') ?></strong>
                </p>
            </div>
        </div>
    </div>
</div>
