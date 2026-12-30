<?php
$pdo = db();
$lid = active_lembaga_id();
require_role(['admin_utama', 'admin_lembaga']);

// Daftar 3 key wajib sistem (hanya baris pertamanya yang dikunci, duplikatnya tetap boleh dihapus)
$lockedCoreIds = [];
foreach (['nis', 'nama_lengkap', 'jenis_kelamin'] as $lk) {
    $minId = $pdo->query("SELECT MIN(id) FROM form_fields WHERE field_key = " . $pdo->quote($lk))->fetchColumn();
    if ($minId) $lockedCoreIds[] = (int)$minId;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $act = $_POST['act'] ?? '';

    if ($act === 'save_field') {
        $fid = (int)($_POST['id'] ?? 0);
        $jenjangId = !empty($_POST['jenjang_id']) ? (int)$_POST['jenjang_id'] : null;
        $kelompok = $_POST['kelompok'];
        $label = trim($_POST['field_label']);
        $rawKey = trim($_POST['field_key'] ?? '');
        $cleanKey = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '_', $rawKey ?: $label), '_'));
        if ($cleanKey === '') $cleanKey = 'kolom_' . time();

        $type = $_POST['field_type'];
        $opts = trim($_POST['field_options'] ?? '');
        $placeholder = trim($_POST['placeholder'] ?? '');
        $req = isset($_POST['is_required']) ? 1 : 0;
        $active = isset($_POST['is_active']) ? 1 : 0;
        $search = isset($_POST['show_in_search']) ? 1 : 0;
        $print = isset($_POST['show_in_print']) ? 1 : 0;
        $urutan = (int)$_POST['urutan'];

        if ($fid > 0) {
            $existing = $pdo->prepare("SELECT * FROM form_fields WHERE id = ?");
            $existing->execute([$fid]);
            $old = $existing->fetch();
            if ($old) {
                $finalKey = ((int)$old['is_core'] === 1) ? $old['field_key'] : $cleanKey;
                $finalGroup = ((int)$old['is_core'] === 1) ? $old['kelompok'] : $kelompok;
                $finalType = ((int)$old['is_core'] === 1) ? $old['field_type'] : $type;

                $pdo->prepare("UPDATE form_fields SET jenjang_id=?, kelompok=?, field_key=?, field_label=?, field_type=?, field_options=?, placeholder=?, is_required=?, is_active=?, show_in_search=?, show_in_print=?, urutan=? WHERE id=?")
                    ->execute([$jenjangId, $finalGroup, $finalKey, $label, $finalType, $opts, $placeholder, $req, $active, $search, $print, $urutan, $fid]);
                set_flash('success', "Kolom '$label' berhasil diperbarui.");
            }
        } else {
            // Cegah duplikasi key pada lembaga & jenjang yang sama
            $dup = $pdo->prepare("SELECT id FROM form_fields WHERE field_key = ? AND COALESCE(lembaga_id,0) IN (0, ?) AND COALESCE(jenjang_id,0) = COALESCE(?,0) LIMIT 1");
            $dup->execute([$cleanKey, $lid, $jenjangId]);
            if ($dup->fetch()) {
                $cleanKey .= '_' . substr((string)time(), -4);
            }

            $pdo->prepare("INSERT INTO form_fields (lembaga_id, jenjang_id, kelompok, field_key, field_label, field_type, field_options, placeholder, is_required, is_core, is_active, show_in_search, show_in_print, urutan) VALUES (?,?,?,?,?,?,?,?,?,0,?,?,?,?)")
                ->execute([$lid, $jenjangId, $kelompok, $cleanKey, $label, $type, $opts, $placeholder, $req, $active, $search, $print, $urutan]);
            set_flash('success', "Kolom dinamis baru '$label' berhasil ditambahkan.");
        }
        log_aktivitas('FORM_BUILDER', 'Pengaturan Formulir', $label);
        $redir = '?page=form_builder' . (!empty($_POST['filter_jenjang']) ? '&jenjang_id=' . (int)$_POST['filter_jenjang'] : '');
        header('Location: ' . $redir); exit;
    }

    if ($act === 'toggle_active') {
        $fid = (int)$_POST['id'];
        $row = $pdo->query("SELECT field_key, is_active, field_label FROM form_fields WHERE id = $fid")->fetch();
        if ($row && !in_array($fid, $lockedCoreIds, true)) {
            $next = (int)$row['is_active'] === 1 ? 0 : 1;
            $pdo->prepare("UPDATE form_fields SET is_active = ? WHERE id = ?")->execute([$next, $fid]);
            set_flash('success', "Status kolom '{$row['field_label']}' diubah menjadi " . ($next ? 'Aktif' : 'Disembunyikan') . ".");
        } else {
            set_flash('error', 'Kolom identitas utama (NIS, Nama Lengkap, Jenis Kelamin) wajib aktif.');
        }
        header('Location: ?page=form_builder'); exit;
    }

    if ($act === 'delete_field') {
        $fid = (int)$_POST['id'];
        if (in_array($fid, $lockedCoreIds, true)) {
            set_flash('error', 'Kolom identitas wajib utama (NIS, Nama Lengkap, Jenis Kelamin) tidak dapat dihapus.');
        } else {
            $pdo->prepare("DELETE FROM form_fields WHERE id = ?")->execute([$fid]);
            log_aktivitas('DELETE_FIELD', 'Pengaturan Formulir', "Hapus kolom ID $fid");
            set_flash('success', 'Kolom formulir berhasil dihapus.');
        }
        header('Location: ?page=form_builder'); exit;
    }

    if ($act === 'bulk_delete') {
        $ids = array_map('intval', $_POST['selected_ids'] ?? []);
        $deletable = array_values(array_diff($ids, $lockedCoreIds));
        if ($deletable) {
            $in = implode(',', $deletable);
            $deletedCount = $pdo->exec("DELETE FROM form_fields WHERE id IN ($in)");
            log_aktivitas('BULK_DELETE_FIELD', 'Pengaturan Formulir', "Hapus massal $deletedCount kolom");
            set_flash('success', "$deletedCount kolom terpilih berhasil dihapus.");
        } else {
            set_flash('error', 'Tidak ada kolom yang dapat dihapus pada pilihan Anda.');
        }
        header('Location: ?page=form_builder'); exit;
    }

    if ($act === 'deduplicate') {
        $deleted = $pdo->exec("
            DELETE f1 FROM form_fields f1
            INNER JOIN form_fields f2
            ON f1.field_key = f2.field_key
            AND COALESCE(f1.lembaga_id, 0) = COALESCE(f2.lembaga_id, 0)
            AND COALESCE(f1.jenjang_id, 0) = COALESCE(f2.jenjang_id, 0)
            AND f1.id > f2.id
        ");
        log_aktivitas('DEDUPLICATE_FIELD', 'Pengaturan Formulir', "Membersihkan $deleted kolom duplikat");
        set_flash('success', "Berhasil membersihkan $deleted baris kolom yang dobel/duplikat.");
        header('Location: ?page=form_builder'); exit;
    }
}

$jenjangList = $pdo->query("SELECT * FROM jenjang WHERE lembaga_id = $lid")->fetchAll();
$filterJenjang = (int)($_GET['jenjang_id'] ?? 0);
$filterKelompok = $_GET['kelompok'] ?? '';
$fields = get_form_fields($lid, $filterJenjang ?: null, false);
if ($filterKelompok !== '') {
    $fields = array_values(array_filter($fields, fn($f) => $f['kelompok'] === $filterKelompok));
}

// Hitung jumlah kolom duplikat secara global pada lembaga ini
$dupCount = (int)$pdo->query("
    SELECT COUNT(*) FROM form_fields f1
    INNER JOIN form_fields f2
    ON f1.field_key = f2.field_key
    AND COALESCE(f1.lembaga_id, 0) = COALESCE(f2.lembaga_id, 0)
    AND COALESCE(f1.jenjang_id, 0) = COALESCE(f2.jenjang_id, 0)
    AND f1.id > f2.id
")->fetchColumn();

$fieldsById = [];
foreach ($fields as $f) {
    $fieldsById[(int)$f['id']] = $f;
}
?>
<div class="page-header">
    <div>
        <h1>Pengaturan Formulir Dinamis (Form Builder)</h1>
        <p>Tambah kolom, ubah label, atur urutan, hapus kolom/duplikat, dan sesuaikan formulir per jenjang.</p>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;">
        <?php if ($dupCount > 0): ?>
            <form method="POST" data-confirm="Hapus otomatis <?= $dupCount ?> baris kolom yang dobel/duplikat?">
                <?= csrf_field() ?>
                <input type="hidden" name="act" value="deduplicate">
                <button type="submit" class="btn btn-warning"><i class="fa-solid fa-broom"></i> Bersihkan <?= $dupCount ?> Duplikat</button>
            </form>
        <?php endif; ?>
        <button type="button" class="btn btn-primary" onclick="openFieldModal(0)"><i class="fa-solid fa-plus"></i> Tambah Kolom Baru</button>
    </div>
</div>

<?php if ($dupCount > 0): ?>
<div class="alert alert-danger">
    <i class="fa-solid fa-triangle-exclamation"></i>
    <div>
        Ditemukan <strong><?= $dupCount ?> baris kolom yang dobel</strong> di database (kemungkinan akibat impor SQL lebih dari satu kali).
        Klik tombol <strong>Bersihkan <?= $dupCount ?> Duplikat</strong> di kanan atas untuk menghapus semua duplikat secara otomatis.
    </div>
</div>
<?php endif; ?>

<div class="card">
    <div style="display:flex;justify-content:space-between;align-items:flex-end;flex-wrap:wrap;gap:12px;margin-bottom:14px;">
        <form method="GET" class="filter-bar" style="margin-bottom:0;flex:1;">
            <input type="hidden" name="page" value="form_builder">
            <div class="form-group" style="max-width:260px;">
                <label>Filter Jenjang</label>
                <select name="jenjang_id" onchange="this.form.submit()">
                    <option value="0">Semua Jenjang (Global)</option>
                    <?php foreach ($jenjangList as $j): ?>
                        <option value="<?= $j['id'] ?>" <?= $filterJenjang === (int)$j['id'] ? 'selected' : '' ?>><?= e($j['nama_jenjang']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="max-width:250px;">
                <label>Filter Kelompok Data</label>
                <select name="kelompok" onchange="this.form.submit()">
                    <option value="">Semua Kelompok</option>
                    <option value="B_Siswa" <?= $filterKelompok==='B_Siswa'?'selected':'' ?>>B. Identitas Siswa</option>
                    <option value="C_OrangTua" <?= $filterKelompok==='C_OrangTua'?'selected':'' ?>>C. Data Orang Tua/Wali</option>
                    <option value="D_Riwayat" <?= $filterKelompok==='D_Riwayat'?'selected':'' ?>>D. Riwayat Pendidikan</option>
                    <option value="E_Tambahan" <?= $filterKelompok==='E_Tambahan'?'selected':'' ?>>E. Data Tambahan (Kustom)</option>
                </select>
            </div>
        </form>

        <form method="POST" id="bulkDeleteForm" data-confirm="Hapus seluruh kolom yang dicentang?" onsubmit="return prepareBulkDelete()">
            <?= csrf_field() ?>
            <input type="hidden" name="act" value="bulk_delete">
            <div id="bulkHiddenInputs"></div>
            <button type="submit" class="btn btn-danger"><i class="fa-solid fa-trash-can"></i> Hapus Terpilih (<span id="selectedCount">0</span>)</button>
        </form>
    </div>

    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th width="36"><input type="checkbox" id="checkAllFields" onclick="toggleAllFieldChecks(this)" style="width:auto;"></th>
                    <th>Urutan</th>
                    <th>Kelompok</th>
                    <th>Label Kolom</th>
                    <th>Tipe Input</th>
                    <th>Wajib</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$fields): ?>
                    <tr><td colspan="8" class="empty-state">Tidak ada kolom formulir pada filter ini.</td></tr>
                <?php else:
                    $seenKeys = [];
                    foreach ($fields as $f):
                        $fid = (int)$f['id'];
                        $isCore = (int)$f['is_core'] === 1;
                        $isLocked = in_array($fid, $lockedCoreIds, true);
                        $sig = $f['field_key'] . '|' . ($f['lembaga_id'] ?? 0) . '|' . ($f['jenjang_id'] ?? 0);
                        $isDuplicateRow = isset($seenKeys[$sig]);
                        $seenKeys[$sig] = true;
                ?>
                <tr style="<?= $isDuplicateRow ? 'background:rgba(239,68,68,0.06);' : '' ?>">
                    <td>
                        <?php if (!$isLocked): ?>
                            <input type="checkbox" class="chk-field" value="<?= $fid ?>" onchange="updateSelectedCount()" style="width:auto;">
                        <?php endif; ?>
                    </td>
                    <td><strong>#<?= (int)$f['urutan'] ?></strong></td>
                    <td><span class="badge badge-info"><?= e($f['kelompok']) ?></span></td>
                    <td>
                        <strong><?= e($f['field_label']) ?></strong>
                        <?php if ($isDuplicateRow): ?>
                            <span class="badge badge-danger">DOBEL</span>
                        <?php endif; ?>
                        <br>
                        <small style="color:var(--text-muted)">
                            key: <code><?= e($f['field_key']) ?></code>
                            <?= $isCore ? '• <span style="color:var(--primary)">Bawaan</span>' : '• <span style="color:var(--accent)">Tambahan</span>' ?>
                        </small>
                    </td>
                    <td><?= e($f['field_type']) ?></td>
                    <td><?= (int)$f['is_required'] === 1 ? '<span class="badge badge-danger">Wajib</span>' : 'Opsional' ?></td>
                    <td><?= (int)$f['is_active'] === 1 ? '<span class="badge badge-success">Aktif</span>' : '<span class="badge badge-warning">Disembunyikan</span>' ?></td>
                    <td>
                        <div style="display:flex;gap:5px;flex-wrap:wrap;">
                            <button type="button" class="btn btn-outline btn-sm" onclick="openFieldModal(<?= $fid ?>)">
                                <i class="fa-solid fa-pen"></i> Edit
                            </button>

                            <?php if (!$isLocked): ?>
                                <form method="POST">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="act" value="toggle_active">
                                    <input type="hidden" name="id" value="<?= $fid ?>">
                                    <button type="submit" class="btn btn-warning btn-sm" title="Sembunyikan/Tampilkan sementara">
                                        <i class="fa-solid <?= (int)$f['is_active']===1 ? 'fa-eye-slash' : 'fa-eye' ?>"></i>
                                    </button>
                                </form>

                                <form method="POST" data-confirm="Hapus permanen kolom '<?= e($f['field_label']) ?>'?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="act" value="delete_field">
                                    <input type="hidden" name="id" value="<?= $fid ?>">
                                    <button type="submit" class="btn btn-danger btn-sm"><i class="fa-solid fa-trash"></i> Hapus</button>
                                </form>
                            <?php else: ?>
                                <span class="badge badge-info" title="Kolom wajib sistem"><i class="fa-solid fa-lock"></i> Wajib Utama</span>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal-backdrop" id="modalField">
    <div class="modal-box" style="max-width:620px;">
        <div class="modal-header">
            <h3 id="fTitle">Tambah Kolom Formulir</h3>
            <button type="button" class="btn btn-outline btn-sm" onclick="closeFieldModal()">Tutup</button>
        </div>
        <form method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="act" value="save_field">
            <input type="hidden" name="id" id="ff_id" value="0">
            <input type="hidden" name="filter_jenjang" value="<?= $filterJenjang ?>">
            <div class="grid-2">
                <div class="form-group">
                    <label>Kelompok Data *</label>
                    <select name="kelompok" id="ff_kelompok">
                        <option value="B_Siswa">B. Identitas Siswa</option>
                        <option value="C_OrangTua">C. Data Orang Tua/Wali</option>
                        <option value="D_Riwayat">D. Riwayat Pendidikan</option>
                        <option value="E_Tambahan" selected>E. Data Tambahan</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Berlaku untuk Jenjang</label>
                    <select name="jenjang_id" id="ff_jenjang">
                        <option value="">Semua Jenjang</option>
                        <?php foreach ($jenjangList as $j): ?>
                            <option value="<?= $j['id'] ?>"><?= e($j['nama_jenjang']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="grid-2">
                <div class="form-group"><label>Label / Nama Kolom *</label><input type="text" name="field_label" id="ff_label" required></div>
                <div class="form-group"><label>Key Unik (Otomatis jika kosong)</label><input type="text" name="field_key" id="ff_key" placeholder="contoh: nomor_kip"></div>
            </div>
            <div class="grid-2">
                <div class="form-group">
                    <label>Jenis Input *</label>
                    <select name="field_type" id="ff_type">
                        <option value="text">Teks</option>
                        <option value="number">Angka</option>
                        <option value="date">Tanggal</option>
                        <option value="select">Pilihan Dropdown</option>
                        <option value="radio">Radio Button</option>
                        <option value="checkbox">Checkbox</option>
                        <option value="textarea">Textarea</option>
                        <option value="file_photo">Upload Foto</option>
                        <option value="file_doc">Upload Dokumen</option>
                    </select>
                </div>
                <div class="form-group"><label>Urutan Tampil</label><input type="number" name="urutan" id="ff_urutan" value="50"></div>
            </div>
            <div class="grid-2">
                <div class="form-group"><label>Opsi Pilihan (Pisahkan koma)</label><input type="text" name="field_options" id="ff_opts" placeholder="Contoh: Ya,Tidak atau A,B,AB,O"></div>
                <div class="form-group"><label>Placeholder (Opsional)</label><input type="text" name="placeholder" id="ff_placeholder" placeholder="Teks bantuan di input"></div>
            </div>
            <div style="display:flex;flex-wrap:wrap;gap:16px;margin-bottom:16px;">
                <label style="display:flex;align-items:center;gap:6px;"><input type="checkbox" name="is_required" id="ff_req" style="width:auto;"> Wajib Diisi</label>
                <label style="display:flex;align-items:center;gap:6px;"><input type="checkbox" name="is_active" id="ff_act" checked style="width:auto;"> Aktif Tampil</label>
                <label style="display:flex;align-items:center;gap:6px;"><input type="checkbox" name="show_in_search" id="ff_search" style="width:auto;"> Masuk Pencarian</label>
                <label style="display:flex;align-items:center;gap:6px;"><input type="checkbox" name="show_in_print" id="ff_print" checked style="width:auto;"> Tampil di Cetak Buku Induk</label>
            </div>
            <button type="submit" class="btn btn-primary"><i class="fa-solid fa-save"></i> Simpan Konfigurasi Kolom</button>
        </form>
    </div>
</div>

<script>
const FIELDS_BY_ID = <?= json_encode($fieldsById, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

function openFieldModal(fieldId) {
    const f = fieldId ? FIELDS_BY_ID[fieldId] : null;
    const isCore = !!(f && Number(f.is_core) === 1);

    document.getElementById('fTitle').textContent = f ? ('Edit Kolom: ' + f.field_label) : 'Tambah Kolom Formulir Baru';
    document.getElementById('ff_id').value = f ? f.id : 0;
    document.getElementById('ff_kelompok').value = f ? f.kelompok : 'E_Tambahan';
    document.getElementById('ff_kelompok').disabled = isCore;
    document.getElementById('ff_jenjang').value = f ? (f.jenjang_id || '') : '';
    document.getElementById('ff_label').value = f ? f.field_label : '';
    document.getElementById('ff_key').value = f ? f.field_key : '';
    document.getElementById('ff_key').readOnly = isCore;
    document.getElementById('ff_type').value = f ? f.field_type : 'text';
    document.getElementById('ff_type').disabled = isCore;
    document.getElementById('ff_urutan').value = f ? f.urutan : 50;
    document.getElementById('ff_opts').value = f ? (f.field_options || '') : '';
    document.getElementById('ff_placeholder').value = f ? (f.placeholder || '') : '';
    document.getElementById('ff_req').checked = f ? Number(f.is_required) === 1 : false;
    document.getElementById('ff_act').checked = f ? Number(f.is_active) === 1 : true;
    document.getElementById('ff_search').checked = f ? Number(f.show_in_search) === 1 : false;
    document.getElementById('ff_print').checked = f ? Number(f.show_in_print) === 1 : true;

    document.getElementById('modalField').classList.add('open');
}

function closeFieldModal() {
    document.getElementById('modalField').classList.remove('open');
}

function toggleAllFieldChecks(master) {
    document.querySelectorAll('.chk-field').forEach(c => c.checked = master.checked);
    updateSelectedCount();
}

function updateSelectedCount() {
    const cnt = document.querySelectorAll('.chk-field:checked').length;
    document.getElementById('selectedCount').textContent = cnt;
}

function prepareBulkDelete() {
    const checked = Array.from(document.querySelectorAll('.chk-field:checked'));
    if (!checked.length) {
        alert('Centang minimal satu kolom yang ingin dihapus.');
        return false;
    }
    const container = document.getElementById('bulkHiddenInputs');
    container.innerHTML = '';
    checked.forEach(c => {
        const inp = document.createElement('input');
        inp.type = 'hidden';
        inp.name = 'selected_ids[]';
        inp.value = c.value;
        container.appendChild(inp);
    });
    return true;
}
</script>