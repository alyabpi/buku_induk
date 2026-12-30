<?php
$pdo = db();
$lid = active_lembaga_id();
require_role(['admin_utama', 'admin_lembaga', 'operator']);

$jenjangs = $pdo->prepare("SELECT * FROM jenjang WHERE lembaga_id=?");
$jenjangs->execute([$lid]);
$jenjangList = $jenjangs->fetchAll();

$kelases = $pdo->prepare("SELECT * FROM kelas WHERE lembaga_id=? ORDER BY tingkat, nama_kelas");
$kelases->execute([$lid]);
$kelasList = $kelases->fetchAll();

$fields = get_form_fields($lid, null, true);
$templateFields = array_values(array_filter($fields, fn($f) => !in_array($f['field_type'], ['file_photo', 'file_doc'], true)));
?>
<div class="page-header">
    <div>
        <h1>Impor Data Excel</h1>
        <p>Unduh template `.xlsx` / `.csv`, lakukan validasi duplikasi, lihat pratinjau, dan impor ke database.</p>
    </div>
</div>

<div class="grid-2">
    <div class="card">
        <div class="card-header"><div class="card-title"><i class="fa-solid fa-download"></i> 1. Template & Petunjuk Pengisian</div></div>
        <p style="margin-bottom:12px;">Template dibuat otomatis mengikuti struktur kolom Formulir Dinamis pada lembaga Anda.</p>
        <ul style="margin-left:18px;margin-bottom:16px;color:var(--text-muted);line-height:1.8;">
            <li>Kolom <code>nis</code> dan <code>nama_lengkap</code> wajib diisi.</li>
            <li>Kolom <code>jenis_kelamin</code> diisi <code>L</code> atau <code>P</code>.</li>
            <li>Format tanggal: <code>YYYY-MM-DD</code> atau <code>DD/MM/YYYY</code>.</li>
            <li>Sistem otomatis memeriksa duplikasi NIS, NISN, dan NIK di database.</li>
        </ul>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <button type="button" class="btn btn-success" onclick="downloadTemplate()"><i class="fa-solid fa-file-excel"></i> Unduh Template Excel (.xlsx)</button>
            <button type="button" class="btn btn-outline" onclick="downloadCsvTemplate()"><i class="fa-solid fa-file-csv"></i> Unduh Template CSV</button>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><div class="card-title"><i class="fa-solid fa-upload"></i> 2. Unggah, Validasi & Impor</div></div>
        <div class="grid-2">
            <div class="form-group">
                <label>Target Jenjang *</label>
                <select id="impJenjang">
                    <?php foreach ($jenjangList as $j): ?>
                        <option value="<?= $j['id'] ?>"><?= e($j['nama_jenjang']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Target Kelas Default</label>
                <select id="impKelas">
                    <option value="">-- Tanpa Kelas --</option>
                    <?php foreach ($kelasList as $k): ?>
                        <option value="<?= $k['id'] ?>"><?= e($k['nama_kelas']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="form-group">
            <label>Pilih Berkas Excel (.xlsx / .xls / .csv)</label>
            <input type="file" id="impFile" accept=".xlsx,.xls,.csv">
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <button type="button" class="btn btn-warning" onclick="processExcelImport(true)"><i class="fa-solid fa-magnifying-glass-chart"></i> Validasi Saja (Cek Duplikasi)</button>
            <button type="button" class="btn btn-primary" onclick="processExcelImport(false)"><i class="fa-solid fa-cloud-arrow-up"></i> Validasi & Impor ke Database</button>
        </div>
    </div>
</div>

<div class="card" id="impReportCard" style="display:none;">
    <div class="card-header"><div class="card-title">Laporan Validasi & Hasil Impor</div></div>
    <div id="impSummary"></div>
    <div id="impErrors" style="margin-top:12px;"></div>
    <div id="impPreviewWrap" class="table-responsive" style="margin-top:14px;"></div>
</div>

<script>
const FORM_SCHEMA = <?= json_encode($templateFields, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

function notifyUser(msg, type = 'success') {
    if (typeof showToast === 'function') showToast(msg, type);
    else alert(msg);
}

function toggleBusy(active) {
    if (typeof setLoading === 'function') setLoading(active);
}

function ensureXLSXLoaded() {
    return new Promise((resolve, reject) => {
        if (typeof XLSX !== 'undefined') return resolve();
        const s = document.createElement('script');
        s.src = 'https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js';
        s.onload = () => typeof XLSX !== 'undefined' ? resolve() : reject(new Error('Library Excel gagal dimuat.'));
        s.onerror = () => reject(new Error('Tidak dapat memuat library Excel (periksa koneksi internet) atau gunakan format .CSV.'));
        document.head.appendChild(s);
    });
}

function parseCsvFallback(text) {
    const lines = text.split(/\r?\n/).filter(l => l.trim() !== '');
    if (lines.length < 2) return [];
    const sep = lines[0].includes(';') && !lines[0].includes(',') ? ';' : ',';
    const headers = lines[0].split(sep).map(h => h.replace(/^"|"$/g, '').trim());
    return lines.slice(1).map(line => {
        const cols = line.split(sep).map(c => c.replace(/^"|"$/g, '').trim());
        const obj = {};
        headers.forEach((h, i) => { obj[h] = cols[i] ?? ''; });
        return obj;
    });
}

async function downloadTemplate() {
    try {
        await ensureXLSXLoaded();
        const headers = FORM_SCHEMA.map(f => f.field_key);
        const sampleRow = {};
        FORM_SCHEMA.forEach(f => {
            if (f.field_key === 'nis') sampleRow[f.field_key] = '2610001';
	    else if (f.field_key === 'nisn') sampleRow[f.field_key] = '0081234567';
            else if (f.field_key === 'nama_lengkap') sampleRow[f.field_key] = 'Ahmad Fauzi';
            else if (f.field_key === 'jenis_kelamin') sampleRow[f.field_key] = 'L';
            else if (f.field_type === 'date') sampleRow[f.field_key] = '2009-08-17';
            else sampleRow[f.field_key] = '';
        });

        const guideRows = FORM_SCHEMA.map(f => ({
            'Nama Kolom (Header)': f.field_key,
            'Label': f.field_label,
            'Status': Number(f.is_required) === 1 ? 'WAJIB' : 'OPSIONAL',
            'Tipe / Pilihan': f.field_options ? f.field_type + ' (' + f.field_options + ')' : f.field_type
        }));
	const nisnColIdx = headers.indexOf('nisn');
	if (nisnColIdx >= 0) {
    	const colLetter = XLSX.utils.encode_col(nisnColIdx);
    	for (let r = 1; r <= 500; r++) {
        const cellRef = colLetter + r;
        if (ws1[cellRef]) { ws1[cellRef].t = 's'; ws1[cellRef].z = '@'; }
    		}
	}
        const wb = XLSX.utils.book_new();
        const ws1 = XLSX.utils.json_to_sheet([sampleRow], { header: headers });
        const ws2 = XLSX.utils.json_to_sheet(guideRows);
        XLSX.utils.book_append_sheet(wb, ws1, 'Template_Siswa');
        XLSX.utils.book_append_sheet(wb, ws2, 'Petunjuk_Pengisian');
        XLSX.writeFile(wb, 'Template_Impor_Buku_Induk.xlsx');
    } catch (err) {
        notifyUser(err.message, 'error');
    }
}

function downloadCsvTemplate() {
    const headers = FORM_SCHEMA.map(f => f.field_key);
    const sample = headers.map(k => {
        if (k === 'nis') return '20260001';
        if (k === 'nama_lengkap') return 'Ahmad Fauzi';
        if (k === 'jenis_kelamin') return 'L';
        return '';
    });
    const csv = headers.join(',') + '\n' + sample.join(',') + '\n';
    const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = 'Template_Impor_Buku_Induk.csv';
    a.click();
}

async function readSpreadsheetRows(file) {
    const isCsv = file.name.toLowerCase().endsWith('.csv');
    if (isCsv && typeof XLSX === 'undefined') {
        const text = await file.text();
        return parseCsvFallback(text);
    }
    await ensureXLSXLoaded();
    const buf = await file.arrayBuffer();
    const wb = XLSX.read(new Uint8Array(buf), { type: 'array' });
    const ws = wb.Sheets[wb.SheetNames[0]];
    return XLSX.utils.sheet_to_json(ws, { defval: '', raw: false });
}

function renderPreviewTable(rows) {
    if (!rows.length) return '';
    const cols = Object.keys(rows[0]).slice(0, 7);
    const head = cols.map(c => `<th>${c}</th>`).join('');
    const body = rows.slice(0, 5).map(r => `<tr>${cols.map(c => `<td>${r[c] ?? ''}</td>`).join('')}</tr>`).join('');
    return `<h4>Pratinjau 5 Baris Pertama:</h4><table class="data-table"><thead><tr>${head}</tr></thead><tbody>${body}</tbody></table>`;
}

async function processExcelImport(dryRun = false) {
    const fileInput = document.getElementById('impFile');
    const reportCard = document.getElementById('impReportCard');
    const summaryEl = document.getElementById('impSummary');
    const errorsEl = document.getElementById('impErrors');
    const previewEl = document.getElementById('impPreviewWrap');

    if (!fileInput.files.length) {
        notifyUser('Pilih berkas Excel/CSV terlebih dahulu!', 'error');
        return;
    }

    reportCard.style.display = 'block';
    summaryEl.innerHTML = `<div class="alert alert-success"><i class="fa-solid fa-spinner fa-spin"></i> Sedang membaca dan memvalidasi berkas...</div>`;
    errorsEl.innerHTML = '';
    previewEl.innerHTML = '';
    toggleBusy(true);

    try {
        const rows = await readSpreadsheetRows(fileInput.files[0]);
        if (!rows.length) {
            throw new Error('Tidak ditemukan baris data di sheet pertama berkas Anda.');
        }

        previewEl.innerHTML = renderPreviewTable(rows);

        const res = await fetch('api.php?action=import_students', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': '<?= e(csrf_token()) ?>'
            },
            body: JSON.stringify({
                csrf_token: '<?= e(csrf_token()) ?>',
                jenjang_id: document.getElementById('impJenjang').value,
                kelas_id: document.getElementById('impKelas').value,
                dry_run: dryRun,
                rows: rows
            })
        });

        const rawText = await res.text();
        let json;
        try {
            json = JSON.parse(rawText);
        } catch (parseErr) {
            throw new Error('Respons server tidak valid: ' + rawText.slice(0, 200));
        }

        if (!res.ok || !json.ok) {
            throw new Error(json.message || 'Gagal memproses impor.');
        }

        const labelMode = json.dry_run ? 'Hasil Validasi (Belum Disimpan)' : 'Impor Selesai';
        summaryEl.innerHTML = `<div class="alert alert-success"><strong>${labelMode}:</strong> <strong>${json.sukses}</strong> baris valid/berhasil, <strong>${json.gagal.length}</strong> baris gagal/dilewati.</div>`;
        errorsEl.innerHTML = json.gagal.length
            ? `<div class="alert alert-danger"><div><strong>Daftar Baris Bermasalah:</strong><ul style="margin-left:18px;margin-top:6px;">${json.gagal.map(g => `<li>${g}</li>`).join('')}</ul></div></div>`
            : '';

        notifyUser(json.dry_run ? `Validasi selesai: ${json.sukses} valid.` : `Berhasil mengimpor ${json.sukses} siswa!`);
    } catch (err) {
        summaryEl.innerHTML = `<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> ${err.message}</div>`;
        notifyUser(err.message, 'error');
    } finally {
        toggleBusy(false);
    }
}
</script>