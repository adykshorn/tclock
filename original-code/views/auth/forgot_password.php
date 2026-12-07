<div class="row justify-content-center">
    <div class="col-md-6">
        <div class="card border-0 shadow-sm">
            <div class="card-body p-4">
                <h1 class="h4 mb-3">Reset password</h1>
                <p class="text-muted">Enter your employee account and email address. A reset code will be emailed if the address matches.</p>
                <form method="post" action="/index.php?action=forgot-password">
                    <div class="mb-3">
                        <label class="form-label">Employee</label>
                        <select name="user_id" class="form-select" data-searchable required>
                            <option value="">Select your name</option>
                            <?php foreach ($users as $loginUser): ?>
                                <option value="<?= (int) $loginUser['id'] ?>"><?= e($loginUser['full_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Email address</label>
                        <input type="email" name="email" class="form-control" required>
                    </div>
                    <button class="btn btn-dark">Send reset code</button>
                    <a href="/index.php?page=reset-password" class="btn btn-link">Already have a code?</a>
                </form>
            </div>
        </div>
    </div>
</div>

