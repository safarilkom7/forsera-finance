<?php

use App\Enums\StatusPersetujuanPengeluaran;
use App\Exports\PengeluaranExport;
use App\Models\Item;
use App\Models\JenisPengeluaran;
use App\Models\Pengeluaran;
use App\Models\Satuan;
use App\Models\User;
use App\Services\PengaturanService;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Border;

function siapkanItem(): Item
{
    $satuan = Satuan::factory()->create(['nama' => 'Kilogram Uji', 'singkatan' => 'kgu']);

    return Item::factory()->create([
        'nama' => 'Beras Uji',
        'satuan_default_id' => $satuan->id,
        'jenis_pengeluaran_id' => JenisPengeluaran::query()->firstOrFail()->id,
        'harga_terakhir' => 14_000,
    ]);
}

it('menghitung total dari detail item di server', function () {
    $master = masterDasar();
    $item = siapkanItem();

    $staf = pengguna(User::ROLE_STAF, [$master['resto']]);

    $this->actingAs($staf)->post('/pengeluaran', [
        'tanggal' => now()->toDateString(),
        'unit_usaha_id' => $master['resto']->id,
        'jenis_pengeluaran_id' => $item->jenis_pengeluaran_id,
        'metode_pembayaran_id' => $master['tunai']->id,
        'total_nominal' => 1_000,
        'detail' => [
            ['item_id' => $item->id, 'jumlah' => 2, 'satuan_id' => $item->satuan_default_id, 'harga_satuan' => '14.000'],
            ['item_id' => $item->id, 'jumlah' => 3, 'satuan_id' => $item->satuan_default_id, 'harga_satuan' => '2.000'],
        ],
    ])->assertRedirect(route('pengeluaran.index'));

    $pengeluaran = Pengeluaran::query()->with('detail')->latest('id')->first();

    expect($pengeluaran->total_nominal)->toBe(34_000)
        ->and($pengeluaran->detail)->toHaveCount(2)
        ->and($pengeluaran->detail->sum('subtotal'))->toBe(34_000)
        ->and($pengeluaran->dari_kas_harian)->toBeTrue();
});

it('menolak pengeluaran tanpa detail dan tanpa total', function () {
    $master = masterDasar();
    $item = siapkanItem();

    $staf = pengguna(User::ROLE_STAF, [$master['resto']]);

    $this->actingAs($staf)->post('/pengeluaran', [
        'tanggal' => now()->toDateString(),
        'unit_usaha_id' => $master['resto']->id,
        'jenis_pengeluaran_id' => $item->jenis_pengeluaran_id,
        'metode_pembayaran_id' => $master['tunai']->id,
        'total_nominal' => 0,
        'detail' => [],
    ])->assertSessionHasErrors('total_nominal');

    expect(Pengeluaran::query()->count())->toBe(0);
});

it('menahan pengeluaran staf di atas batas untuk persetujuan Owner', function () {
    $master = masterDasar();

    app(PengaturanService::class)->set('batas_persetujuan_pengeluaran', 100_000);

    $staf = pengguna(User::ROLE_STAF, [$master['resto']]);
    $owner = pengguna(User::ROLE_OWNER);
    $admin = pengguna(User::ROLE_ADMIN);

    $jenis = JenisPengeluaran::query()->firstOrFail();

    $this->actingAs($staf)->post('/pengeluaran', [
        'tanggal' => now()->toDateString(),
        'unit_usaha_id' => $master['resto']->id,
        'jenis_pengeluaran_id' => $jenis->id,
        'metode_pembayaran_id' => $master['transfer']->id,
        'total_nominal' => 150_000,
    ])->assertRedirect(route('pengeluaran.index'));

    $pengeluaran = Pengeluaran::query()->latest('id')->firstOrFail();

    expect($pengeluaran->status_persetujuan)->toBe(StatusPersetujuanPengeluaran::MENUNGGU);

    $this->actingAs($admin)
        ->post(route('pengeluaran.setujui', $pengeluaran))
        ->assertForbidden();

    $this->actingAs($owner)
        ->post(route('pengeluaran.setujui', $pengeluaran))
        ->assertRedirect(route('pengeluaran.index'));

    $pengeluaran->refresh();

    expect($pengeluaran->status_persetujuan)->toBe(StatusPersetujuanPengeluaran::DISETUJUI)
        ->and($pengeluaran->disetujui_oleh)->toBe($owner->id);
});

it('owner dapat menolak pengeluaran yang menunggu', function () {
    $master = masterDasar();

    $staf = pengguna(User::ROLE_STAF, [$master['resto']]);
    $owner = pengguna(User::ROLE_OWNER);

    $pengeluaran = Pengeluaran::factory()->menunggu()->create([
        'unit_usaha_id' => $master['resto']->id,
        'dibuat_oleh' => $staf->id,
    ]);

    $this->actingAs($owner)
        ->post(route('pengeluaran.tolak', $pengeluaran))
        ->assertRedirect(route('pengeluaran.index'));

    expect($pengeluaran->refresh()->status_persetujuan)->toBe(StatusPersetujuanPengeluaran::DITOLAK);
});

it('menyertakan rincian item dalam ekspor pengeluaran tanpa menggandakan total transaksi', function () {
    Excel::fake();

    $master = masterDasar();
    $owner = pengguna(User::ROLE_OWNER);
    $jenis = JenisPengeluaran::query()->firstOrFail();
    $satuan = Satuan::factory()->create(['nama' => 'Kilogram Ekspor', 'singkatan' => 'kgx']);
    $item = Item::factory()->create([
        'nama' => 'Beras Ekspor',
        'satuan_default_id' => $satuan->id,
        'jenis_pengeluaran_id' => $jenis->id,
    ]);

    $pengeluaran = Pengeluaran::factory()->create([
        'unit_usaha_id' => $master['resto']->id,
        'jenis_pengeluaran_id' => $jenis->id,
        'metode_pembayaran_id' => $master['tunai']->id,
        'total_nominal' => 34_000,
        'dibuat_oleh' => $owner->id,
    ]);

    $pengeluaran->detail()->createMany([
        ['item_id' => $item->id, 'jumlah' => 2, 'satuan_id' => $satuan->id, 'harga_satuan' => 14_000, 'subtotal' => 28_000],
        ['item_id' => $item->id, 'jumlah' => 3, 'satuan_id' => $satuan->id, 'harga_satuan' => 2_000, 'subtotal' => 6_000],
    ]);

    Pengeluaran::factory()->create([
        'unit_usaha_id' => $master['resto']->id,
        'jenis_pengeluaran_id' => $jenis->id,
        'metode_pembayaran_id' => $master['tunai']->id,
        'total_nominal' => 5_000,
        'dibuat_oleh' => $owner->id,
    ]);

    $dari = now()->startOfYear()->toDateString();
    $sampai = now()->endOfYear()->toDateString();

    $this->actingAs($owner)
        ->get(route('pengeluaran.export', ['dari' => $dari, 'sampai' => $sampai]))
        ->assertOk();

    Excel::assertDownloaded('pengeluaran-'.$dari.'-'.$sampai.'.xlsx', function ($export) {
        expect($export)->toBeInstanceOf(PengeluaranExport::class);

        $sheet = (new Spreadsheet)->getActiveSheet();
        $sheet->setCellValue('A1', 'Tanggal');
        $sheet->setCellValue('N3', 'Data');
        $export->styles($sheet);

        expect($sheet->getStyle('A1')->getFill()->getStartColor()->getARGB())->toBe('FF1E3A5F')
            ->and($sheet->getStyle('A2')->getBorders()->getTop()->getBorderStyle())->toBe(Border::BORDER_THIN)
            ->and(array_key_exists('G', $export->columnFormats()))->toBeFalse()
            ->and($export->columnFormats()['I'])->toBe('"Rp" #,##0')
            ->and($export->columnWidths()['G'])->toBe(12)
            ->and($export->columnWidths()['H'])->toBe(20);

        expect($export->headings())->toContain('Item', 'Jumlah', 'Satuan', 'Harga satuan')
            ->and($export->array())->toHaveCount(3);

        $rows = $export->array();
        $itemRows = array_values(array_filter($rows, fn (array $row) => $row[5] === 'Beras Ekspor'));

        expect($itemRows)->toHaveCount(2)
            ->and($itemRows[0][6])->toBe('2.000')
            ->and($itemRows[0][7])->toBe('Kilogram Ekspor')
            ->and($itemRows[0][8])->toBe(14_000)
            ->and($itemRows[0][9])->toBe(28_000)
            ->and($itemRows[0][4])->toBe(34_000)
            ->and($itemRows[1][4])->toBeNull()
            ->and(array_values(array_filter($rows, fn (array $row) => $row[5] === null))[0][4])->toBe(5_000);

        return true;
    });
});
