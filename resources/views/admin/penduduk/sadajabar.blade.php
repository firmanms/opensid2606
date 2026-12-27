@extends('admin.layouts.index')

@section('title')
    <h1>SadaJabar — Data Individu</h1>
@endsection

@section('breadcrumb')
    <li><a href="{{ site_url('penduduk') }}">Penduduk</a></li>
    <li class="active">SadaJabar</li>
@endsection

@section('content')
    @include('admin.layouts.components.notifikasi')

    <div class="box box-primary">
        <div class="box-header with-border" style="background: #1e88e5; color: #fff;">
            <h3 class="box-title">Data Individu — {{ $penduduk->nik }} ({{ $penduduk->nama }})</h3>
            <div style="margin-top: 8px; font-size: 12px;" id="wizard-progress-label">Blok 1 dari 8</div>
            <div class="progress progress-xs" style="margin: 6px 0 0; background: rgba(255,255,255,0.25);">
                <div id="wizard-progress-bar" class="progress-bar progress-bar-success" style="width: 12.5%"></div>
            </div>
        </div>

        <form action="{{ site_url('gudang_penduduk/sadajabar_individu_save/' . $penduduk->id) }}" method="post" id="form-sadajabar-individu">
            <input type="hidden" name="{{ get_instance()->security->get_csrf_token_name() }}" value="{{ get_instance()->security->get_csrf_hash() }}">
            <input type="hidden" name="action_type" id="action_type" value="draft">
            <input type="hidden" name="current_block" id="current_block" value="{{ $saved['current_block'] ?? 1 }}">

            <div class="box-body" id="wizard-container">
                <p class="text-muted"><i class="fa fa-spinner fa-spin"></i> Memuat referensi pertanyaan SadaJabar...</p>
            </div>

            <div class="box-footer" style="display: flex; justify-content: space-between; flex-wrap: wrap; gap: 8px;">
                <div>
                    <a href="{{ site_url('penduduk') }}" class="btn btn-danger"><i class="fa fa-times"></i> Batal</a>
                    <button type="button" id="btn-prev" class="btn btn-default" style="display: none;"><i class="fa fa-arrow-left"></i> Sebelumnya</button>
                </div>
                <div>
                    <button type="submit" id="btn-draft" class="btn btn-warning"><i class="fa fa-save"></i> Simpan Draft</button>
                    <button type="button" id="btn-next" class="btn btn-primary">Selanjutnya <i class="fa fa-arrow-right"></i></button>
                    <button type="submit" id="btn-final" class="btn btn-success" style="display: none;"><i class="fa fa-check"></i> Simpan &amp; Kirim Final</button>
                </div>
            </div>
        </form>
    </div>

    <script>
        (function () {
            var saved = @json($saved ?? []);
            var autoFill = @json($autoFill ?? []);
            var current = parseInt(document.getElementById('current_block').value || '1', 10);
            var totalBlocks = 8;

            function renderStep(step) {
                current = step;
                document.getElementById('current_block').value = step;
                document.getElementById('wizard-progress-label').textContent = 'Blok ' + step + ' dari ' + totalBlocks;
                document.getElementById('wizard-progress-bar').style.width = ((step / totalBlocks) * 100) + '%';

                var blocks = document.querySelectorAll('.wizard-block');
                for (var i = 0; i < blocks.length; i++) {
                    blocks[i].style.display = (parseInt(blocks[i].getAttribute('data-step'), 10) === step) ? 'block' : 'none';
                }

                document.getElementById('btn-prev').style.display = step > 1 ? 'inline-block' : 'none';
                document.getElementById('btn-next').style.display = step < totalBlocks ? 'inline-block' : 'none';
                document.getElementById('btn-final').style.display = step === totalBlocks ? 'inline-block' : 'none';
            }

            fetch('{{ base_url("assets/sadajabar_individu_schema.json") }}')
                .then(function (r) { return r.json(); })
                .then(function (schema) {
                    var container = document.getElementById('wizard-container');
                    container.innerHTML = '';
                    totalBlocks = schema.blocks.length || 1;
                    if (isNaN(current) || current < 1 || current > totalBlocks) current = 1;

                    schema.blocks.forEach(function (blk, idx) {
                        var step = idx + 1;
                        var div = document.createElement('div');
                        div.className = 'wizard-block';
                        div.setAttribute('data-step', step);
                        div.style.display = 'none';

                        var h4 = document.createElement('h4');
                        h4.innerHTML = '<span class="label label-primary">' + blk.number + '</span> ' + blk.header;
                        div.appendChild(h4);
                        div.appendChild(document.createElement('hr'));

                        var row = document.createElement('div');
                        row.className = 'row';

                        var qs = schema.questions.filter(function (q) { return q.block_id === blk.id; });
                        qs.forEach(function (q, qIdx) {
                            var col = document.createElement('div');
                            col.className = 'col-md-4 form-group';

                            var lbl = document.createElement('label');
                            lbl.textContent = (qIdx + 1) + '. ' + q.label + (q.required ? '*' : '');
                            col.appendChild(lbl);

                            var val = saved[q.name] !== undefined ? saved[q.name] : '';
                            if (val === '') {
                                var lblLow = String(q.label || '').toLowerCase();
                                if (lblLow.includes('nomor induk kependudukan') || lblLow === 'nik') val = autoFill.nik || '';
                                else if (lblLow.includes('nomor kartu keluarga')) val = autoFill.no_kk || '';
                                else if (lblLow === 'nama' || lblLow.startsWith('nama*')) val = autoFill.nama || '';
                                else if (lblLow.includes('no hp')) val = autoFill.no_hp || '';
                                else if (lblLow.includes('email')) val = autoFill.email || '';
                                else if (lblLow.includes('tempat lahir')) val = autoFill.tempat_lahir || '';
                                else if (lblLow.includes('tanggal lahir')) val = autoFill.tanggal_lahir || '';
                                else if (lblLow.includes('nama ibu')) val = autoFill.nama_ibu || '';
                                else if (lblLow.startsWith('rt')) val = autoFill.rt || '';
                                else if (lblLow.startsWith('rw')) val = autoFill.rw || '';
                                else if (lblLow.startsWith('dusun')) val = autoFill.dusun || '';
                                else if (lblLow.startsWith('alamat (domisili)')) val = autoFill.alamat || '';
                                else if (lblLow.includes('kabupaten/kota sesuai domisili')) val = autoFill.kabupaten || '';
                                else if (lblLow.includes('kecamatan sesuai domisili')) val = autoFill.kecamatan || '';
                                else if (lblLow.includes('desa/kelurahan sesuai domisili')) val = autoFill.desa || '';
                            }

                            var isDateField = q.type === 'date' || lblLow.includes('tanggal lahir') || lblLow.includes('kapan mulai menggunakan') || lblLow.includes('kapan berhenti menggunakan');
                            var forceText = isDateField || lblLow.startsWith('rt') || lblLow.startsWith('rw') || lblLow.startsWith('dusun') || lblLow.includes('negara domisili') || lblLow.includes('nomor induk kependudukan') || lblLow === 'nama' || lblLow.startsWith('nama*') || lblLow.includes('kelas tertinggi') || lblLow.includes('jumlah usaha') || lblLow.includes('jumlah pekerja') || lblLow.includes('jumlah anak') || lblLow.includes('usia kehamilan');
                            if (!forceText && q.options && q.options.length > 0) {
                                var sel = document.createElement('select');
                                sel.name = q.name;
                                sel.className = 'form-control';
                                var opt0 = document.createElement('option');
                                opt0.value = '';
                                opt0.textContent = '-- Pilih --';
                                sel.appendChild(opt0);

                                q.options.forEach(function (o) {
                                    var opt = document.createElement('option');
                                    opt.value = o.value + ' - ' + o.label;
                                    opt.textContent = o.value + ' - ' + o.label;
                                    if (val && (val === opt.value || String(o.value) === String(val) || (String(val).length >= 4 && String(o.value) === String(val).slice(0, String(o.value).length)))) opt.selected = true;
                                    sel.appendChild(opt);
                                });
                                col.appendChild(sel);
                            } else if (q.type === 'textarea' || lblLow.includes('alamat (domisili)') || lblLow === 'email') {
                                var ta = document.createElement('textarea');
                                ta.name = q.name;
                                ta.className = 'form-control';
                                ta.rows = 2;
                                ta.value = val;
                                col.appendChild(ta);
                            } else {
                                var inp = document.createElement('input');
                                if (isDateField) {
                                    inp.type = 'date';
                                } else if (q.type === 'number' || q.type === 'integer') {
                                    inp.type = 'number';
                                } else {
                                    inp.type = 'text';
                                }
                                inp.name = q.name;
                                inp.className = 'form-control';
                                inp.value = val;
                                if (lblLow.includes('nomor induk kependudukan')) {
                                    inp.readOnly = true;
                                }
                                col.appendChild(inp);
                            }
                            if (q.definition) {
                                var def = document.createElement('div');
                                def.style.cssText = 'background:#e8f4fd;color:#0c5460;padding:6px 10px;border-radius:6px;margin-top:6px;font-size:12px;';
                                def.innerHTML = '<i class="fa fa-info-circle"></i> ';
                                def.appendChild(document.createTextNode(q.definition));
                                col.appendChild(def);
                            }
                            row.appendChild(col);
                        });

                        div.appendChild(row);
                        container.appendChild(div);
                    });

                    renderStep(current);
                });

            document.getElementById('btn-prev').onclick = function () {
                if (current > 1) renderStep(current - 1);
            };
            document.getElementById('btn-next').onclick = function () {
                if (current < totalBlocks) renderStep(current + 1);
            };
            document.getElementById('btn-draft').onclick = function () {
                document.getElementById('action_type').value = 'draft';
            };
            document.getElementById('btn-final').onclick = function () {
                document.getElementById('action_type').value = 'final';
            };
        })();
    </script>
@endsection
