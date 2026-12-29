<div class="position-relative">
    <input type="password" name="password" id="user-password" class="form-control pe-5"
        placeholder="<?= $passwordPlaceholder ?>" required>
    <button type="button" class="btn border-0 text-secondary position-absolute end-0 top-0 h-100" id="toggle-password"
        aria-controls="user-password" aria-label="Mostrar senha" title="Mostrar senha">
        <i class="bi bi-eye" aria-hidden="true"></i>
    </button>
</div>
<script>
    document.getElementById('toggle-password').addEventListener('click', function () {
        const input = document.getElementById('user-password');
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        this.title = show ? 'Ocultar senha' : 'Mostrar senha';
        this.setAttribute('aria-label', this.title);
        this.firstElementChild.className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
    });
</script>
