@extends('admin.layouts.index')
@include('admin.layouts.components.asset_peta')

@section('title')
    <h1>SadaJabar — Data Keluarga</h1>
@endsection

@section('breadcrumb')
    <li><a href="{{ site_url('keluarga') }}">Keluarga</a></li>
    <li class="active">SadaJabar</li>
@endsection

@section('content')
    @include('admin.layouts.components.notifikasi')

    <div class="box box-primary">
        <div class="box-header with-border" style="background: #1e88e5; color: #fff;">
            <h3 class="box-title">Data Keluarga — {{ $kk->no_kk }} ({{ $kk->nama_kepala ?? '-' }})</h3>
            <div style="margin-top: 8px; font-size: 12px;" id="wizard-progress-label">Blok 1 dari 4</div>
            <div class="progress progress-xs" style="margin: 6px 0 0; background: rgba(255,255,255,0.25);">
                <div id="wizard-progress-bar" class="progress-bar progress-bar-success" style="width: 25%"></div>
            </div>
        </div>

        <form action="{{ site_url('gudang_penduduk/sadajabar_save/' . $kk->id) }}" method="post" id="form-sadajabar">
            <input type="hidden" name="{{ get_instance()->security->get_csrf_token_name() }}" value="{{ get_instance()->security->get_csrf_hash() }}">
            <input type="hidden" name="action_type" id="action_type" value="draft">
            <input type="hidden" name="current_block" id="current_block" value="{{ $saved['current_block'] ?? 1 }}">

            <div class="box-body">
                <!-- BLOK 1: KETERANGAN TEMPAT -->
                <div class="wizard-block" data-block="1">
                    <h4><span class="label label-primary">I</span> KETERANGAN TEMPAT</h4>
                    <hr>
                    <div class="row">
                        <div class="col-md-4 form-group">
                            <label>1. Pilih Kabupaten/Kota</label>
                            <select name="kabupaten" id="sj_kabupaten" class="form-control select2" required></select>
                        </div>
                        <div class="col-md-4 form-group">
                            <label>2. Pilih Kecamatan</label>
                            <select name="kecamatan" id="sj_kecamatan" class="form-control select2" required></select>
                        </div>
                        <div class="col-md-4 form-group">
                            <label>3. Pilih Desa/Kelurahan</label>
                            <select name="desa" id="sj_desa" class="form-control select2" required></select>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-2 form-group">
                            <label>4. RT*</label>
                            <input type="text" name="rt" class="form-control" value="{{ $saved['rt'] ?? ($kk->rt ?? '') }}" required>
                        </div>
                        <div class="col-md-2 form-group">
                            <label>5. RW*</label>
                            <input type="text" name="rw" class="form-control" value="{{ $saved['rw'] ?? ($kk->rw ?? '') }}" required>
                        </div>
                        <div class="col-md-4 form-group">
                            <label>6. Dusun</label>
                            <input type="text" name="dusun" class="form-control" value="{{ $saved['dusun'] ?? ($kk->dusun ?? '') }}">
                        </div>
                        <div class="col-md-4 form-group">
                            <label>7. Alamat*</label>
                            <input type="text" name="alamat" class="form-control" value="{{ $saved['alamat'] ?? ($kk->alamat ?? '') }}" required>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-4 form-group">
                            <label>8. Nomor Kartu Keluarga*</label>
                            <input type="text" name="no_kk_display" class="form-control" value="{{ $kk->no_kk }}" readonly>
                        </div>
                        <div class="col-md-4 form-group">
                            <label>9. Jumlah Anggota Keluarga*</label>
                            <input type="number" name="jumlah_anggota" class="form-control" value="{{ $saved['jumlah_anggota'] ?? count($anggota) }}" min="1" required>
                        </div>
                        <div class="col-md-4 form-group">
                            <label>10. Nama Anggota Keluarga* (Kepala Keluarga)</label>
                            <input type="text" name="nama_kepala" class="form-control" value="{{ $saved['nama_kepala'] ?? ($kk->nama_kepala ?? '') }}" required>
                        </div>
                    </div>
                </div>

                <!-- BLOK 2: PERUMAHAN -->
                <div class="wizard-block" data-block="2" style="display: none;">
                    <h4><span class="label label-primary">II</span> PERUMAHAN</h4>
                    <hr>
                    <div class="row">
                        <div class="col-md-6 form-group">
                            <label>1. Titik Koordinat Rumah (Lat, Lng)</label>
                            <div class="input-group" style="margin-bottom: 6px;">
                                <input type="text" name="koordinat_rumah" id="sj_koordinat" class="form-control" value="{{ $saved['koordinat_rumah'] ?? '' }}" placeholder="Contoh: -6.890448, 107.599411">
                                <span class="input-group-btn">
                                    <button type="button" id="btn-gps" class="btn btn-info"><i class="fa fa-crosshairs"></i> GPS</button>
                                    <button type="button" id="btn-toggle-map" class="btn btn-warning"><i class="fa fa-map-marker"></i> Peta</button>
                                </span>
                            </div>
                            <div id="sj-map-wrap" style="display: none; height: 240px; border: 1px solid #ddd; border-radius: 6px;"></div>
                        </div>
                        <div class="col-md-6 form-group">
                            <label>2. Foto Rumah (URL atau Upload)</label>
                            <input type="text" name="foto_rumah" id="sj_foto_url" class="form-control" value="{{ $saved['foto_rumah'] ?? '' }}" placeholder="Masukkan URL foto rumah..." style="margin-bottom: 6px;">
                            <input type="file" id="sj_foto_file" accept="image/jpeg,image/png,image/webp" class="form-control">
                            <small class="text-muted">Upload file disiapkan (preview lokal); URL akan tersimpan ke DataHub.</small>
                            <div id="sj-foto-preview" style="margin-top: 6px;"></div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-4 form-group">
                            <label>3. Status Kepemilikan Rumah*</label>
                            <select name="status_kepemilikan_rumah" class="form-control">
                                @foreach (['1 - Milik sendiri', '2 - Kontrak/sewa', '3 - Bebas sewa', '4 - Dinas', '5 - Lainnya'] as $opt)
                                    <option value="{{ $opt }}" @selected(($saved['status_kepemilikan_rumah'] ?? '') === $opt)>{{ $opt }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4 form-group">
                            <label>4. Jenis Lantai Terluas*</label>
                            <select name="jenis_lantai" class="form-control">
                                @foreach (['1 - Marmer/granit', '2 - Keramik', '3 - Parket/vinil/karpet', '4 - Ubin/tegel/teraso', '5 - Kayu/papan', '6 - Semen/bata merah', '7 - Bambu', '8 - Tanah', '10 - Keramik/granit/marmer/ubin/tegel/teraso', '9 - Lainnya'] as $opt)
                                    <option value="{{ $opt }}" @selected(($saved['jenis_lantai'] ?? '') === $opt)>{{ $opt }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4 form-group">
                            <label>5. Luas Lantai* (m2)</label>
                            <input type="number" name="luas_lantai" class="form-control" value="{{ $saved['luas_lantai'] ?? '' }}" placeholder="Contoh: 98">
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-4 form-group">
                            <label>6. Jenis Dinding Terluas*</label>
                            <select name="jenis_dinding" class="form-control">
                                @foreach (['1 - Tembok', '2 - Plesteran anyaman bambu/kawat', '3 - Kayu/papan', '4 - Anyaman bambu', '5 - Batang kayu', '6 - Bambu', '7 - Lainnya'] as $opt)
                                    <option value="{{ $opt }}" @selected(($saved['jenis_dinding'] ?? '') === $opt)>{{ $opt }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4 form-group">
                            <label>7. Jenis Atap Terluas*</label>
                            <select name="jenis_atap" class="form-control">
                                @foreach (['1 - Beton', '2 - Genteng', '3 - Seng', '4 - Asbes', '5 - Bambu', '6 - Kayu/sirap', '7 - Jerami/ijuk/daun-daunan/rumbia', '8 - Lainnya'] as $opt)
                                    <option value="{{ $opt }}" @selected(($saved['jenis_atap'] ?? '') === $opt)>{{ $opt }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4 form-group">
                            <label>8. Sumber Air Minum Utama*</label>
                            <select name="sumber_air" class="form-control">
                                @foreach (['1 - Air kemasan bermerk', '2 - Air isi ulang', '3 - Leding', '4 - Sumur bor/pompa', '5 - Sumur terlindung', '6 - Sumur tak terlindung', '7 - Mata air terlindung', '8 - Mata air tak terlindung', '9 - Air permukaan (sungai/danau/waduk/kolam/irigasi)', '10 - Air hujan', '11 - Lainnya', '12 - Air kemasan/isi ulang'] as $opt)
                                    <option value="{{ $opt }}" @selected(($saved['sumber_air'] ?? '') === $opt)>{{ $opt }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-4 form-group">
                            <label>9. Sumber Penerangan Utama*</label>
                            <select name="sumber_listrik" class="form-control">
                                @foreach (['1 - Listrik PLN dengan meteran', '2 - Listrik PLN tanpa meteran', '3 - Listrik non-PLN', '4 - Bukan listrik'] as $opt)
                                    <option value="{{ $opt }}" @selected(($saved['sumber_listrik'] ?? '') === $opt)>{{ $opt }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4 form-group">
                            <label>10. Daya Terpasang*</label>
                            <select name="daya_terpasang" class="form-control">
                                @foreach (['1 - 450 watt', '2 - 900 watt', '3 - 1.300 watt', '4 - 2.200 watt', '5 - > 2.200 watt', '6 - <= 900 watt', '7 - Tanpa meteran'] as $opt)
                                    <option value="{{ $opt }}" @selected(($saved['daya_terpasang'] ?? '') === $opt)>{{ $opt }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4 form-group">
                            <label>11. ID Pelanggan PLN</label>
                            <input type="text" name="id_pln" class="form-control" value="{{ $saved['id_pln'] ?? '' }}" placeholder="Masukkan ID pelanggan PLN">
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-3 form-group">
                            <label>12. Bahan Bakar Memasak*</label>
                            <select name="bahan_bakar_memasak" class="form-control">
                                @foreach (['1 - Listrik', '2 - Elpiji 5,5 kg/blue gaz', '3 - Elpiji 12 kg', '4 - Elpiji 3 kg', '5 - Gas kota/biogas', '6 - Minyak tanah', '7 - Briket', '8 - Arang', '9 - Kayu bakar', '10 - Tidak memasak di rumah', '11 - Lainnya', '12 - Listrik/gas'] as $opt)
                                    <option value="{{ $opt }}" @selected(($saved['bahan_bakar_memasak'] ?? '') === $opt)>{{ $opt }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3 form-group">
                            <label>13. Fasilitas BAB*</label>
                            <select name="fasilitas_bab" class="form-control">
                                @foreach (['1 - Ada, digunakan hanya Anggota Keluarga sendiri', '2 - Ada, digunakan bersama Anggota Keluarga dari keluarga tertentu', '3 - Ada, di MCK komunal', '4 - Ada, di MCK umum/siapapun menggunakan', '5 - Ada, Anggota Keluarga tidak menggunakan', '6 - Tidak ada'] as $opt)
                                    <option value="{{ $opt }}" @selected(($saved['fasilitas_bab'] ?? '') === $opt)>{{ $opt }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3 form-group">
                            <label>14. Jenis Kloset*</label>
                            <select name="jenis_kloset" class="form-control">
                                @foreach (['1 - Leher angsa', '2 - Plengsengan dengan tutup', '3 - Plengsengan tanpa tutup', '4 - Cemplung/cubluk'] as $opt)
                                    <option value="{{ $opt }}" @selected(($saved['jenis_kloset'] ?? '') === $opt)>{{ $opt }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3 form-group">
                            <label>15. Pembuangan Akhir Tinja*</label>
                            <select name="pembuangan_tinja" class="form-control">
                                @foreach (['1 - Tangki septik', '2 - IPAL', '3 - Kolam/sawah/sungai/danau/laut', '4 - Lubang tanah', '5 - Pantai/tanah lapang/kebun', '6 - Lainnya'] as $opt)
                                    <option value="{{ $opt }}" @selected(($saved['pembuangan_tinja'] ?? '') === $opt)>{{ $opt }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>

                <!-- BLOK 3: ASET (32 PERTANYAAN) -->
                <div class="wizard-block" data-block="3" style="display: none;">
                    <h4><span class="label label-primary">VII</span> ASET</h4>
                    <hr>
                    <div class="row">
                        <div class="col-md-4 form-group">
                            <label>1. Kepemilikan Aset*</label>
                            <select name="aset_kepemilikan" class="form-control">
                                @foreach (['1 - Ya memiliki aset', '2 - Tidak memiliki aset'] as $opt)
                                    <option value="{{ $opt }}" @selected(($saved['aset_kepemilikan'] ?? '') === $opt)>{{ $opt }}</option>
                                @endforeach
                            </select>
                        </div>
                        @php
                            $asetYaTidak = [
                                ['2. Aset Bergerak Tabung Gas*', 'aset_tabung_gas'],
                                ['3. Aset Bergerak Lemari Es*', 'aset_lemari_es'],
                                ['4. Aset Bergerak AC*', 'aset_ac'],
                                ['5. Aset Bergerak Pemanas Air*', 'aset_pemanas_air'],
                                ['6. Aset Bergerak Telepon Rumah*', 'aset_telepon'],
                                ['7. Aset Bergerak TV Datar*', 'aset_tv'],
                                ['8. Aset Bergerak Emas Perhiasan*', 'aset_emas'],
                                ['9. Aset Bergerak Komputer/Laptop/Tablet*', 'aset_komputer'],
                                ['10. Aset Bergerak Sepeda Motor*', 'aset_motor'],
                            ];
                        @endphp
                        @foreach ($asetYaTidak as [$lbl, $name])
                            <div class="col-md-4 form-group">
                                <label>{{ $lbl }}</label>
                                <select name="{{ $name }}" class="form-control">
                                    @foreach (['1 - Ya', '2 - Tidak'] as $opt)
                                        <option value="{{ $opt }}" @selected(($saved[$name] ?? '2 - Tidak') === $opt)>{{ $opt }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endforeach
                        <div class="col-md-4 form-group">
                            <label>11. Jumlah Sepeda Motor*</label>
                            <input type="number" name="jumlah_motor" class="form-control" value="{{ $saved['jumlah_motor'] ?? 0 }}" min="0">
                        </div>
                        <div class="col-md-4 form-group">
                            <label>12. Nilai Total Aset Sepeda Motor (Rp)*</label>
                            <input type="number" name="nilai_motor" class="form-control" value="{{ $saved['nilai_motor'] ?? 0 }}" min="0">
                        </div>
                        <div class="col-md-4 form-group">
                            <label>13. Aset Bergerak Sepeda*</label>
                            <select name="aset_sepeda" class="form-control">
                                @foreach (['1 - Ya', '2 - Tidak'] as $opt)
                                    <option value="{{ $opt }}" @selected(($saved['aset_sepeda'] ?? '2 - Tidak') === $opt)>{{ $opt }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4 form-group">
                            <label>14. Aset Bergerak Mobil*</label>
                            <select name="aset_mobil" class="form-control">
                                @foreach (['1 - Ya', '2 - Tidak'] as $opt)
                                    <option value="{{ $opt }}" @selected(($saved['aset_mobil'] ?? '2 - Tidak') === $opt)>{{ $opt }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4 form-group">
                            <label>15. Jumlah Mobil</label>
                            <input type="number" name="jumlah_mobil" class="form-control" value="{{ $saved['jumlah_mobil'] ?? 0 }}" min="0">
                        </div>
                        <div class="col-md-4 form-group">
                            <label>16. Nilai Total Aset Mobil (Rp)</label>
                            <input type="number" name="nilai_mobil" class="form-control" value="{{ $saved['nilai_mobil'] ?? 0 }}" min="0">
                        </div>
                        <div class="col-md-4 form-group">
                            <label>17. Aset Bergerak Perahu*</label>
                            <select name="aset_perahu" class="form-control">
                                @foreach (['1 - Ya', '2 - Tidak'] as $opt)
                                    <option value="{{ $opt }}" @selected(($saved['aset_perahu'] ?? '2 - Tidak') === $opt)>{{ $opt }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4 form-group">
                            <label>18. Aset Bergerak Kapal Perahu Motor*</label>
                            <select name="aset_kapal_motor" class="form-control">
                                @foreach (['1 - Ya', '2 - Tidak'] as $opt)
                                    <option value="{{ $opt }}" @selected(($saved['aset_kapal_motor'] ?? '2 - Tidak') === $opt)>{{ $opt }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4 form-group">
                            <label>19. Jumlah Kapal Perahu Motor</label>
                            <input type="number" name="jumlah_kapal_motor" class="form-control" value="{{ $saved['jumlah_kapal_motor'] ?? 0 }}" min="0">
                        </div>
                        <div class="col-md-4 form-group">
                            <label>20. Nilai Total Kapal Perahu Motor (Rp)</label>
                            <input type="number" name="nilai_kapal_motor" class="form-control" value="{{ $saved['nilai_kapal_motor'] ?? 0 }}" min="0">
                        </div>
                        <div class="col-md-4 form-group">
                            <label>21. Aset Bergerak Smartphone*</label>
                            <select name="aset_smartphone" class="form-control">
                                @foreach (['1 - Ya', '2 - Tidak'] as $opt)
                                    <option value="{{ $opt }}" @selected(($saved['aset_smartphone'] ?? '2 - Tidak') === $opt)>{{ $opt }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4 form-group">
                            <label>22. Aset Tidak Bergerak Lahan Lainnya*</label>
                            <select name="aset_lahan_lain" class="form-control">
                                @foreach (['1 - Ya', '2 - Tidak'] as $opt)
                                    <option value="{{ $opt }}" @selected(($saved['aset_lahan_lain'] ?? '2 - Tidak') === $opt)>{{ $opt }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4 form-group">
                            <label>23. Jumlah Luas Lahan di Tempat Lain*</label>
                            <input type="number" name="luas_lahan_lain" class="form-control" value="{{ $saved['luas_lahan_lain'] ?? 0 }}" min="0">
                        </div>
                        <div class="col-md-4 form-group">
                            <label>24. Total Nilai Jual Lahan Lain (Rp)*</label>
                            <input type="number" name="nilai_lahan_lain" class="form-control" value="{{ $saved['nilai_lahan_lain'] ?? 0 }}" min="0">
                        </div>
                        <div class="col-md-4 form-group">
                            <label>25. Aset Tidak Bergerak Rumah Lainnya*</label>
                            <select name="aset_rumah_lain" class="form-control">
                                @foreach (['1 - Ya', '2 - Tidak'] as $opt)
                                    <option value="{{ $opt }}" @selected(($saved['aset_rumah_lain'] ?? '2 - Tidak') === $opt)>{{ $opt }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4 form-group">
                            <label>26. Jumlah Rumah/Bangunan Lain</label>
                            <input type="number" name="jumlah_rumah_lain" class="form-control" value="{{ $saved['jumlah_rumah_lain'] ?? 0 }}" min="0">
                        </div>
                        <div class="col-md-4 form-group">
                            <label>27. Total Nilai Jual Rumah Lain (Rp)</label>
                            <input type="number" name="nilai_rumah_lain" class="form-control" value="{{ $saved['nilai_rumah_lain'] ?? 0 }}" min="0">
                        </div>
                        @php
                            $ternak = [
                                ['28. Jumlah Ternak Sapi*', 'ternak_sapi'],
                                ['29. Jumlah Ternak Kerbau*', 'ternak_kerbau'],
                                ['30. Jumlah Ternak Kuda*', 'ternak_kuda'],
                                ['31. Jumlah Ternak Babi*', 'ternak_babi'],
                                ['32. Jumlah Ternak Kambing/Domba*', 'ternak_kambing'],
                            ];
                        @endphp
                        @foreach ($ternak as [$lbl, $name])
                            <div class="col-md-4 form-group">
                                <label>{{ $lbl }}</label>
                                <input type="number" name="{{ $name }}" class="form-control" value="{{ $saved[$name] ?? 0 }}" min="0">
                            </div>
                        @endforeach
                    </div>
                </div>

                <!-- BLOK 4: VIII PROGRAM PERLINDUNGAN SOSIAL -->
                <div class="wizard-block" data-block="4" style="display: none;">
                    <h4><span class="label label-primary">VIII</span> PROGRAM PERLINDUNGAN SOSIAL</h4>
                    <hr>
                    <div class="row">
                        <div class="col-md-6 form-group">
                            <label>1. Apakah Pernah Menerima Bantuan Rumah Tidak Layak Huni</label>
                            <select name="rutilahu" class="form-control">
                                @foreach (['2 - Tidak', '1 - Ya'] as $opt)
                                    <option value="{{ $opt }}" @selected(($saved['rutilahu'] ?? '2 - Tidak') === $opt)>{{ $opt }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6 form-group">
                            <label>2. Apakah Pernah Mendapatkan Bantuan Program Jabar Caang</label>
                            <select name="jabar_caang" class="form-control">
                                @foreach (['2 - Tidak', '1 - Ya'] as $opt)
                                    <option value="{{ $opt }}" @selected(($saved['jabar_caang'] ?? '2 - Tidak') === $opt)>{{ $opt }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Catatan Tambahan (Opsional)</label>
                        <textarea name="catatan" class="form-control" rows="3" placeholder="Catatan verifikasi lapangan...">{{ $saved['catatan'] ?? '' }}</textarea>
                    </div>
                </div>
            </div>

            <div class="box-footer" style="display: flex; justify-content: space-between; flex-wrap: wrap; gap: 8px;">
                <div>
                    <a href="{{ site_url('keluarga') }}" class="btn btn-danger"><i class="fa fa-times"></i> Batal</a>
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
            var current = parseInt(document.getElementById('current_block').value || '1', 10);
            if (isNaN(current) || current < 1 || current > 4) current = 1;

            function renderBlock(step) {
                current = step;
                document.getElementById('current_block').value = step;
                document.getElementById('wizard-progress-label').textContent = 'Blok ' + step + ' dari 4';
                document.getElementById('wizard-progress-bar').style.width = (step * 25) + '%';

                var blocks = document.querySelectorAll('.wizard-block');
                for (var i = 0; i < blocks.length; i++) {
                    blocks[i].style.display = (parseInt(blocks[i].getAttribute('data-block'), 10) === step) ? 'block' : 'none';
                }

                document.getElementById('btn-prev').style.display = step > 1 ? 'inline-block' : 'none';
                document.getElementById('btn-next').style.display = step < 4 ? 'inline-block' : 'none';
                document.getElementById('btn-final').style.display = step === 4 ? 'inline-block' : 'none';
            }

            document.getElementById('btn-prev').onclick = function () {
                if (current > 1) renderBlock(current - 1);
            };
            document.getElementById('btn-next').onclick = function () {
                if (current < 4) renderBlock(current + 1);
            };
            document.getElementById('btn-draft').onclick = function () {
                document.getElementById('action_type').value = 'draft';
            };
            document.getElementById('btn-final').onclick = function () {
                document.getElementById('action_type').value = 'final';
            };

            renderBlock(current);

            // Select berjenjang Kabupaten -> Kecamatan -> Desa
            var savedKab = @json($saved['kabupaten'] ?? ($identitas->kode_kabupaten ?? ''));
            var savedKec = @json($saved['kecamatan'] ?? ($identitas->kode_kecamatan ?? ''));
            var savedDesa = @json($saved['desa'] ?? ($identitas->kode_desa ?? ''));

            fetch('{{ base_url("assets/sadajabar_wilayah.json") }}')
                .then(function (r) { return r.json(); })
                .then(function (w) {
                    var elKab = document.getElementById('sj_kabupaten');
                    var elKec = document.getElementById('sj_kecamatan');
                    var elDesa = document.getElementById('sj_desa');

                    function fillSelect(el, items, selectedVal, placeholder) {
                        el.innerHTML = '';
                        var opt0 = document.createElement('option');
                        opt0.value = '';
                        opt0.textContent = placeholder;
                        el.appendChild(opt0);
                        for (var i = 0; i < items.length; i++) {
                            var o = document.createElement('option');
                            o.value = items[i].id + ' - ' + items[i].name;
                            o.dataset.code = items[i].id;
                            o.textContent = items[i].id + ' - ' + items[i].name;
                            if (selectedVal && (o.value === selectedVal || items[i].id === String(selectedVal).slice(0, items[i].id.length))) {
                                o.selected = true;
                            }
                            el.appendChild(o);
                        }
                    }

                    function onKabChange(initKec, initDesa) {
                        var kabCode = (elKab.selectedOptions[0] && elKab.selectedOptions[0].dataset.code) || '';
                        var filteredKec = w.kec.filter(function (k) { return k.kab === kabCode; });
                        fillSelect(elKec, filteredKec, initKec || '', '-- Pilih Kecamatan --');
                        onKecChange(initDesa);
                    }

                    function onKecChange(initDesa) {
                        var kecCode = (elKec.selectedOptions[0] && elKec.selectedOptions[0].dataset.code) || '';
                        var filteredDesa = w.desa.filter(function (d) { return d.kec === kecCode; });
                        fillSelect(elDesa, filteredDesa, initDesa || '', '-- Pilih Desa/Kelurahan --');
                    }

                    fillSelect(elKab, w.kab, savedKab, '-- Pilih Kabupaten/Kota --');
                    onKabChange(savedKec, savedDesa);

                    elKab.onchange = function () { onKabChange('', ''); };
                    elKec.onchange = function () { onKecChange(''); };
                });

            // Peta & GPS untuk Titik Koordinat Rumah
            var mapInstance = null;
            var marker = null;
            function parseLatLng(str) {
                var parts = String(str || '').split(',').map(function (s) { return parseFloat(s.trim()); });
                if (parts.length === 2 && !isNaN(parts[0]) && !isNaN(parts[1])) return parts;
                return [-6.917464, 107.619123];
            }
            function setCoord(lat, lng) {
                document.getElementById('sj_koordinat').value = lat.toFixed(6) + ', ' + lng.toFixed(6);
            }
            function initMap() {
                if (mapInstance || typeof L === 'undefined') return;
                var pos = parseLatLng(document.getElementById('sj_koordinat').value);
                mapInstance = L.map('sj-map-wrap').setView(pos, 14);
                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution: '© OpenStreetMap' }).addTo(mapInstance);
                marker = L.marker(pos, { draggable: true }).addTo(mapInstance);
                marker.on('dragend', function () {
                    var p = marker.getLatLng();
                    setCoord(p.lat, p.lng);
                });
                mapInstance.on('click', function (e) {
                    marker.setLatLng(e.latlng);
                    setCoord(e.latlng.lat, e.latlng.lng);
                });
            }
            document.getElementById('btn-toggle-map').onclick = function () {
                var wrap = document.getElementById('sj-map-wrap');
                var show = wrap.style.display === 'none';
                wrap.style.display = show ? 'block' : 'none';
                if (show) {
                    initMap();
                    setTimeout(function () { if (mapInstance) mapInstance.invalidateSize(); }, 150);
                }
            };
            document.getElementById('btn-gps').onclick = function () {
                if (!navigator.geolocation) return alert('Browser tidak mendukung GPS.');
                navigator.geolocation.getCurrentPosition(function (pos) {
                    setCoord(pos.coords.latitude, pos.coords.longitude);
                    if (mapInstance && marker) {
                        var ll = [pos.coords.latitude, pos.coords.longitude];
                        marker.setLatLng(ll);
                        mapInstance.setView(ll, 16);
                    }
                }, function (err) { alert('Gagal ambil GPS: ' + err.message); });
            };

            // Preview upload foto rumah (siap disambungkan ke endpoint upload nanti)
            document.getElementById('sj_foto_file').onchange = function (e) {
                var file = e.target.files && e.target.files[0];
                var prev = document.getElementById('sj-foto-preview');
                prev.innerHTML = '';
                if (!file) return;
                var img = document.createElement('img');
                img.src = URL.createObjectURL(file);
                img.style.maxHeight = '100px';
                img.style.borderRadius = '6px';
                prev.appendChild(img);
            };

            // Tampilkan kotak definisi dari referensi pertanyaankk.txt
            fetch('{{ base_url("assets/sadajabar_kk_definitions.json") }}')
                .then(function (r) { return r.json(); })
                .then(function (defs) {
                    var groups = document.querySelectorAll('#form-sadajabar .form-group');
                    groups.forEach(function (grp) {
                        var lbl = grp.querySelector('label');
                        if (!lbl) return;
                        var clean = lbl.textContent.replace(/^\d+\.\s*/, '').replace(/\*.*$/, '').replace(/\s*\(.*?\)\s*/g, '').trim().toLowerCase();
                        var match = defs[clean];
                        if (!match) {
                            var words = clean.split(/\s+/).filter(function (w) { return w.length > 2; });
                            var bestScore = 0;
                            for (var k in defs) {
                                if (k.includes(clean) || clean.includes(k)) { match = defs[k]; break; }
                                var score = 0;
                                for (var i = 0; i < words.length; i++) {
                                    if (k.includes(words[i])) score++;
                                }
                                if (score > bestScore && score >= Math.min(2, words.length)) {
                                    bestScore = score;
                                    match = defs[k];
                                }
                            }
                        }
                        if (match) {
                            var div = document.createElement('div');
                            div.style.cssText = 'background:#e8f4fd;color:#0c5460;padding:6px 10px;border-radius:6px;margin-top:6px;font-size:12px;';
                            div.innerHTML = '<i class="fa fa-info-circle"></i> ';
                            div.appendChild(document.createTextNode(match));
                            grp.appendChild(div);
                        }
                    });
                });
        })();
    </script>
@endsection
