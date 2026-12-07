<div class="row justify-content-center">
    <div class="col-md-6">
        <div class="card border-0 shadow-sm">
            <div class="card-body p-4">
                <h1 class="h4 mb-3">Enter reset code</h1>
                <form method="post" action="/index.php?action=reset-password">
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
                        <label class="form-label">Reset code</label>
                        <input type="text" name="code" class="form-control" maxlength="6" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">New password</label>
                        <input type="password" name="password" class="form-control" required>
                    </div>
                    <button class="btn btn-dark">Update password</button>
                </form>
            </div>
        </div>
    </div>
</div>

