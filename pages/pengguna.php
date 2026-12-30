<?php
$pdo = db();
$lid = active_lembaga_id();
require_role(['admin_utama', 'admin_lembaga']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $act = $_POST['act'] ?? '';

    if ($act === 'save') {
        $uid = (int)($_POST['id'] ?? 0);
        $username = trim($_POST['username']);
        $nama = trim($_POST['nama_lengkap']);
        $email = trim($_POST['email']);
        $role = $_POST['role'];
        $targetLembaga = has_role(['admin_utama']) ? (!empty($_POST['lembaga_id']) ? (int)$_POST['lembaga_id'] : null) : $lid;
        if (!has_role(['admin_utama']) && $role === 'admin_utama') $role = 'admin_lembaga';
        $active = isset($_POST['is_active']) ? 1 : 0;
        $pass = $_POST['password'] ?? '';

        if ($uid > 0) {
            if ($pass !== '') {
                $pdo->prepare("UPDATE pengguna SET lembaga_id=?, username=?, password_hash=?, nama_lengkap=?, email=?, role=?, is_active=? WHERE id=?")
                    ->execute([$targetLembaga, $username, password_hash($pass, PASSWORD_BCRYPT), $nama, $email, $role, $active, $uid]);
            } else {
                $pdo->prepare("UPDATE pengguna SET lembaga_id=?, username=?, nama_lengkap=?, email=?, role=?, is_active=? WHERE id=?")
                    ->execute([$targetLembaga, $username, $nama, $email, $role, $active, $uid]);
            }
            set_flash('success', "Pengguna '$username' berhasil diperbarui.");
        } else {
            if ($pass === '') { set_flash('error', 'Kata sandi wajib diisi untuk pengguna baru.'); header('Location: ?page=pengguna'); exit; }
            $pdo->prepare("INSERT INTO pengguna (lembaga_id, username, password_hash, nama_lengkap, email, role, is_active) VALUES (?,?,?,?,?,?,?)")
                ->execute([$targetLembaga, $username, password_hash($pass, PASSWORD_BCRYPT), $nama, $email, $role, $active]);
            set_flash('success', "Pengguna baru '$username' berhasil dibuat.");
        }
        log_aktivitas('SAVE_USER', 'Manajemen Pengguna', "$username ($role)");
        header('Location: ?page=pengguna'); exit;
    }

    if ($act === 'delete') {
        $uid = (int)$_POST['id'];
        if ($uid === (int)current_user()['id']) {
            set_flash('error', 'Tidak dapat menghapus akun yang sedang digunakan.');
        } else {
            $pdo->prepare("DELETE FROM pengguna WHERE id=?")->execute([$uid]);
            log_aktivitas('DELETE_USER', 'Manajemen Pengguna', "Hapus User ID: $uid");
            set_flash('success', 'Pengguna berhasil dihapus.');
        }
        header('Location: ?page=pengguna'); exit;
    }
}

$lembagas = $pdo->query("SELECT id, nama_lembaga FROM lembaga")->fetchAll();
$sqlU = "SELECT p.*, l.nama_lembaga FROM pengguna p LEFT JOIN lembaga l ON p.lembaga_id=l.id";
if (!has_role(['admin_utama'])) $sqlU .= " WHERE p.lembaga_id = $lid";
$sqlU .= " ORDER BY p.id ASC";
$users = $pdo->query($sqlU)->fetchAll();
$usersById = [];
foreach ($users as $u) {
    $usersById[(int)$u['id']] = [
        'id' => $u['id'], 'username' => $u['username'], 'nama_lengkap' => $u['nama_lengkap'],
        'email' => $u['email'], 'role' => $u['role'], 'lembaga_id' => $u['lembaga_id'], 'is_active' => $u['is_active']
    ];
}
$logs = $pdo->query("SELECT * FROM log_aktivitas ORDER BY id DESC LIMIT 50")->fetchAll();
?>
<div class="page-header">
    <div><h1>Manajemen Pengguna & Audit Log</h1><p>Atur akun admin utama, admin lembaga, operator, akses terbatas, serta pantau log aktivitas.</p></div>
    <button type="button" class="btn btn-primary" onclick="openUserModal(0)"><i class="fa-solid fa-user-plus"></i> Tambah Pengguna</button>
</div>

<div class="card">
    <div class="card-header"><div class="card-title"><i class="fa-solid fa-users-gear"></i> Daftar Pengguna Sistem</div></div>
    <div class="table-responsive">
        <table class="data-table">
            <thead><tr><th>Username</th><th>Nama Lengkap</th><th>Peran (Role)</th><th>Lembaga</th><th>Status</th><th>Login Terakhir</th><th>Aksi</th></tr></thead>
            <tbody>
                <?php foreach ($users as $u): ?>
                <tr>
                    <td><strong><?= e($u['username']) ?></strong></td>
                    <td><?= e($u['nama_lengkap']) ?><br><small><?= e($u['email']) ?></small></td>
                    <td><span class="badge badge-info"><?= e(str_replace('_',' ', strtoupper($u['role']))) ?></span></td>
                    <td><?= e($u['nama_lembaga'] ?: 'Semua Lembaga') ?></td>
                    <td><?= $u['is_active'] ? '<span class="badge badge-success">Aktif</span>' : '<span class="badge badge-danger">Nonaktif</span>' ?></td>
                    <td><small><?= e($u['last_login'] ?: '-') ?></small></td>
                    <td style="display:flex;gap:5px;">
                        <button type="button" class="btn btn-outline btn-sm" onclick="openUserModal(<?= (int)$u['id'] ?>)">Edit</button>
                        <?php if ((int)$u['id'] !== (int)current_user()['id']): ?>
                        <form method="POST" data-confirm="Hapus pengguna <?= e($u['username']) ?>?">
                            <?= csrf_field() ?><input type="hidden" name="act" value="delete"><input type="hidden" name="id" value="<?= $u['id'] ?>">
                            <button class="btn btn-danger btn-sm">Hapus</button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <div class="card-header"><div class="card-title"><i class="fa-solid fa-shield-halved"></i> Audit Log Aktivitas Sistem (50 Terakhir)</div></div>
    <div class="table-responsive">
        <table class="data-table">
            <thead><tr><th>Waktu</th><th>Pengguna</th><th>Aksi</th><th>Modul</th><th>Detail</th><th>IP</th></tr></thead>
            <tbody>
                <?php foreach ($logs as $lg): ?>
                <tr>
                    <td><small><?= e($lg['created_at']) ?></small></td>
                    <td><strong><?= e($lg['username']) ?></strong></td>
                    <td><span class="badge badge-info"><?= e($lg['aksi']) ?></span></td>
                    <td><?= e($lg['modul']) ?></td>
                    <td><?= e($lg['detail']) ?></td>
                    <td><small><?= e($lg['ip_address']) ?></small></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal-backdrop" id="modalUser" onclick="if(event.target===this) closeUserModal()">
    <div class="modal-box" style="max-width:540px;">
        <div class="modal-header">
            <h3 id="uTitle">Tambah Pengguna</h3>
            <button type="button" class="btn btn-outline btn-sm" onclick="closeUserModal()">Tutup</button>
        </div>
        <form method="POST">
            <?= csrf_field() ?><input type="hidden" name="act" value="save"><input type="hidden" name="id" id="u_id" value="0">
            <div class="grid-2">
                <div class="form-group"><label>Username *</label><input type="text" name="username" id="u_user" required></div>
                <div class="form-group"><label>Nama Lengkap *</label><input type="text" name="nama_lengkap" id="u_nama" required></div>
                <div class="form-group"><label>Email</label><input type="email" name="email" id="u_email"></div>
                <div class="form-group"><label>Kata Sandi <small>(Kosongkan jika tidak ubah)</small></label><input type="password" name="password" id="u_pass"></div>
                <div class="form-group"><label>Hak Akses (Role) *</label>
                    <select name="role" id="u_role">
                        <?php if (has_role(['admin_utama'])): ?><option value="admin_utama">Admin Utama</option><?php endif; ?>
                        <option value="admin_lembaga">Admin Lembaga</option>
                        <option value="operator">Operator</option>
                        <option value="terbatas">Pengguna Terbatas (Read-Only)</option>
                    </select>
                </div>
                <?php if (has_role(['admin_utama'])): ?>
                <div class="form-group"><label>Lembaga</label>
                    <select name="lembaga_id" id="u_lemb"><option value="">Semua Lembaga</option><?php foreach($lembagas as $lb): ?><option value="<?= $lb['id'] ?>"><?= e($lb['nama_lembaga']) ?></option><?php endforeach; ?></select>
                </div>
                <?php endif; ?>
            </div>
            <div class="form-group"><label style="display:flex;align-items:center;gap:8px;"><input type="checkbox" name="is_active" id="u_act" checked style="width:auto;"> Akun Aktif</label></div>
            <button type="submit" class="btn btn-primary">Simpan Pengguna</button>
        </form>
    </div>
</div>
<script>
const USERS_BY_ID = <?= json_encode($usersById, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
function openUserModal(id) {
    const u = id ? USERS_BY_ID[id] : null;
    document.getElementById('uTitle').textContent = u ? ('Edit Pengguna: ' + u.username) : 'Tambah Pengguna';
    document.getElementById('u_id').value = u ? u.id : 0;
    document.getElementById('u_user').value = u ? u.username : '';
    document.getElementById('u_nama').value = u ? u.nama_lengkap : '';
    document.getElementById('u_email').value = u ? (u.email || '') : '';
    document.getElementById('u_pass').value = '';
    document.getElementById('u_role').value = u ? u.role : 'operator';
    if (document.getElementById('u_lemb')) document.getElementById('u_lemb').value = u ? (u.lembaga_id || '') : '';
    document.getElementById('u_act').checked = u ? Number(u.is_active) === 1 : true;
    document.getElementById('modalUser').classList.add('open');
}
function closeUserModal() {
    document.getElementById('modalUser').classList.remove('open');
}
</script>