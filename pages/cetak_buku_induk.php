<?php
$pdo = db();
$lid = active_lembaga_id();

$jenjangStmt = $pdo->prepare("SELECT * FROM jenjang WHERE lembaga_id = ?");
$jenjangStmt->execute([$lid]);
$jenjangList = $jenjangStmt->fetchAll();

$kelasStmt = $pdo->prepare("SELECT * FROM kelas WHERE lembaga_id = ? ORDER BY tingkat, nama_kelas");
$kelasStmt->execute([$lid]);
$kelasList = $kelasStmt->fetchAll();

$siswaStmt = $pdo->prepare("SELECT s.id, s.nis, s.nama_lengkap, k.nama_kelas, s.tahun_masuk, s.status FROM siswa s LEFT JOIN kelas k ON s.kelas_id = k.id WHERE s.lembaga_id = ? ORDER BY s.nama_lengkap ASC");
$siswaStmt->execute([$lid]);
$siswaList = $siswaStmt->fetchAll();
?>
<div class="page-header">
    <div>
        <h1>Cetak Buku Induk Otomatis</h1>
        <p>Cetak satu siswa, beberapa siswa terpilih, per kelas, per jenjang, per tahun masuk, atau seluruh siswa.</p>
    </div>
    <a href="?page=format_buku_induk" class="btn btn-outline"><i class="fa-solid fa-sliders"></i> Atur Format Kertas & Kop</a>
</div>

<div class="grid-2">
    <div class="card">
        <div class="card-header">
            <div class="card-title"><i class="fa-solid fa-print"></i> Cetak Berdasarkan Kelompok / Filter</div>
        </div>
        <form action="print_buku_induk.php" method="GET" target="_blank">
            <div class="form-group">
                <label>Mode Pencetakan</label>
                <select name="mode" id="printMode" onchange="togglePrintFilter()">
                    <option value="all">Seluruh Siswa</option>
                    <option value="kelas">Berdasarkan Kelas / Rombel</option>
                    <option value="jenjang">Berdasarkan Jenjang</option>
                    <option value="tahun">Berdasarkan Tahun Masuk</option>
                </select>
            </div>
            <div class="form-group" id="pKelasBox" style="display:none;">
                <label>Pilih Kelas</label>
                <select name="kelas_id">
                    <?php foreach ($kelasList as $k): ?>
                        <option value="<?= $k['id'] ?>"><?= e($k['nama_kelas']) ?> (<?= e($k['tahun_ajaran']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" id="pJenjangBox" style="display:none;">
                <label>Pilih Jenjang</label>
                <select name="jenjang_id">
                    <?php foreach ($jenjangList as $j): ?>
                        <option value="<?= $j['id'] ?>"><?= e($j['nama_jenjang']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" id="pTahunBox" style="display:none;">
                <label>Tahun Masuk</label>
                <input type="text" name="tahun_masuk" placeholder="Contoh: 2026">
            </div>
            <div style="display:flex;gap:10px;flex-wrap:wrap;">
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-print"></i> Pratinjau Cetak / Simpan PDF</button>
                <a href="?page=ekspor" class="btn btn-success"><i class="fa-solid fa-file-excel"></i> Format Excel</a>
            </div>
        </form>
    </div>

    <div class="card">
        <div class="card-header">
            <div class="card-title"><i class="fa-solid fa-check-double"></i> Cetak Satu atau Beberapa Siswa</div>
        </div>
        <form action="print_buku_induk.php" method="GET" target="_blank" onsubmit="return collectCheckedIds()">
            <input type="hidden" name="ids" id="selectedPrintIds">
            <div class="form-group">
                <input type="text" id="filterPrintSiswa" placeholder="Cari cepat nama atau NIS..." onkeyup="filterPrintList(this.value)">
            </div>
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
                <label style="display:flex;align-items:center;gap:6px;font-weight:600;cursor:pointer;">
                    <input type="checkbox" onclick="document.querySelectorAll('.chk-print').forEach(c=>{ if(c.closest('label').style.display!=='none') c.checked=this.checked; })" style="width:auto;">
                    Pilih Semua yang Tampil
                </label>
                <small style="color:var(--text-muted)">Total: <?= count($siswaList) ?> siswa</small>
            </div>
            <div id="printSiswaList" style="max-height:240px;overflow-y:auto;border:1px solid var(--border);border-radius:10px;padding:10px;margin-bottom:14px;">
                <?php if (!$siswaList): ?>
                    <p class="empty-state">Belum ada data siswa.</p>
                <?php else: foreach ($siswaList as $s): ?>
                    <label class="print-siswa-item" data-search="<?= e(strtolower($s['nis'] . ' ' . $s['nama_lengkap'] . ' ' . ($s['nama_kelas'] ?? ''))) ?>" style="display:flex;align-items:center;gap:8px;padding:4px 0;font-weight:400;cursor:pointer;">
                        <input type="checkbox" class="chk-print" value="<?= $s['id'] ?>" style="width:auto;">
                        <strong><?= e($s['nis']) ?></strong> - <?= e($s['nama_lengkap']) ?>
                        <small style="color:var(--text-muted)">(<?= e($s['nama_kelas'] ?: '-') ?> • <?= e($s['status']) ?>)</small>
                    </label>
                <?php endforeach; endif; ?>
            </div>
            <button type="submit" class="btn btn-primary"><i class="fa-solid fa-print"></i> Cetak Siswa Terpilih (PDF / Print)</button>
        </form>
    </div>
</div>

<script>
function togglePrintFilter() {
    const m = document.getElementById('printMode').value;
    document.getElementById('pKelasBox').style.display = m === 'kelas' ? 'block' : 'none';
    document.getElementById('pJenjangBox').style.display = m === 'jenjang' ? 'block' : 'none';
    document.getElementById('pTahunBox').style.display = m === 'tahun' ? 'block' : 'none';
}

function filterPrintList(keyword) {
    const q = keyword.toLowerCase().trim();
    document.querySelectorAll('.print-siswa-item').forEach(el => {
        el.style.display = el.dataset.search.includes(q) ? 'flex' : 'none';
    });
}

function collectCheckedIds() {
    const checked = Array.from(document.querySelectorAll('.chk-print:checked')).map(c => c.value);
    if (!checked.length) {
        if (typeof showToast === 'function') showToast('Pilih minimal 1 siswa!', 'error');
        else alert('Pilih minimal 1 siswa!');
        return false;
    }
    document.getElementById('selectedPrintIds').value = checked.join(',');
    return true;
}
</script>