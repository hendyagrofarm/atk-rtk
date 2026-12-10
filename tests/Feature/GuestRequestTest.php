<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
use App\Models\Item;
use App\Models\ItemStock;
use App\Models\Request as Pengajuan;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GuestRequestTest extends TestCase
{
    use RefreshDatabase;

    private Entity $entity;
    private Warehouse $gudang;
    private Item $item;

    protected function setUp(): void
    {
        parent::setUp();

        $this->entity = Entity::forceCreate(['code' => 'ENT1', 'name' => 'Entitas Satu', 'is_active' => true]);
        $this->gudang = Warehouse::forceCreate(['code' => 'GA', 'name' => 'Gudang A', 'is_active' => true]);

        $category = Category::forceCreate(['name' => 'Kertas']);

        $this->item = Item::forceCreate([
            'category_id' => $category->id,
            'code' => 'BRG-001',
            'name' => 'Kertas A4',
            'unit' => 'rim',
            'type' => 'ATK',
            'minimum_stock' => 1,
            'current_stock' => 10,
            'is_active' => true,
        ]);

        ItemStock::forceCreate([
            'entity_id' => $this->entity->id,
            'warehouse_id' => $this->gudang->id,
            'item_id' => $this->item->id,
            'current_stock' => 10,
            'minimum_stock' => 1,
        ]);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'guest_name' => 'Budi Santoso',
            'department' => 'Produksi',
            'entity_id' => $this->entity->id,
            'warehouse_id' => $this->gudang->id,
            'note' => 'Untuk laporan harian',
            'items' => [
                ['item_id' => $this->item->id, 'quantity' => 4, 'note' => ''],
            ],
        ], $overrides);
    }

    private function makeUser(string $role): User
    {
        return User::forceCreate([
            'name' => ucfirst($role),
            'email' => $role . uniqid() . '@test.local',
            'password' => bcrypt('password'),
            'email_verified_at' => now(),
            'role' => $role,
            'is_active' => true,
            'entity_id' => $this->entity->id,
            'warehouse_id' => $this->gudang->id,
        ]);
    }

    private function stock(): int
    {
        return (int) ItemStock::where('item_id', $this->item->id)->value('current_stock');
    }

    public function test_halaman_ambil_barang_bisa_dibuka_tanpa_login(): void
    {
        $this->get(route('guest-requests.create'))
            ->assertOk()
            ->assertSee('Ambil Barang ATK/RTK')
            ->assertSee('Nama Lengkap')
            ->assertSee('Gudang A');
    }

    public function test_lookup_tanpa_login_tidak_membuka_jumlah_stok(): void
    {
        $this->getJson(route('guest-requests.lookup', [
            'code' => 'BRG-001',
            'entity_id' => $this->entity->id,
            'warehouse_id' => $this->gudang->id,
        ]))
            ->assertOk()
            ->assertJsonPath('name', 'Kertas A4')
            ->assertJsonPath('stock', null)
            ->assertJsonPath('available', true);

        $this->getJson(route('guest-requests.lookup', [
            'code' => 'TIDAK-ADA',
            'entity_id' => $this->entity->id,
            'warehouse_id' => $this->gudang->id,
        ]))->assertNotFound();
    }

    public function test_pengajuan_tanpa_login_tersimpan_pending_dan_stok_tidak_berkurang(): void
    {
        // Kembali ke lokasi yang sama agar karyawan berikutnya tidak perlu scan QR ulang.
        $this->post(route('guest-requests.store'), $this->payload())
            ->assertRedirect(route('guest-requests.create', ['entitas' => 'ENT1', 'gudang' => 'GA']))
            ->assertSessionHas('submitted_number');

        $pengajuan = Pengajuan::with('details')->sole();

        $this->assertNull($pengajuan->user_id);
        $this->assertTrue($pengajuan->is_guest);
        $this->assertSame('Budi Santoso', $pengajuan->pic_name);
        $this->assertSame('Produksi', $pengajuan->department);
        $this->assertSame('stock', $pengajuan->request_type);
        $this->assertSame('pending', $pengajuan->status);
        $this->assertSame('Budi Santoso', $pengajuan->requester_name);
        $this->assertSame(10, (int) $pengajuan->details->first()->stock_at_request);
        $this->assertSame(10, $this->stock());
        $this->assertGuest();
    }

    public function test_nomor_pengajuan_tampil_setelah_kirim(): void
    {
        $this->followingRedirects()
            ->post(route('guest-requests.store'), $this->payload())
            ->assertOk()
            ->assertSee('Pengajuan terkirim.')
            ->assertSee(Pengajuan::sole()->request_number);
    }

    public function test_validasi_nama_divisi_dan_barang(): void
    {
        $this->from(route('guest-requests.create'))
            ->post(route('guest-requests.store'), $this->payload([
                'guest_name' => '',
                'department' => '',
                'items' => [],
            ]))
            ->assertRedirect(route('guest-requests.create'))
            ->assertSessionHasErrors(['guest_name', 'department', 'items']);

        $this->assertSame(0, Pengajuan::count());
    }

    public function test_field_jebakan_terisi_tidak_menyimpan_pengajuan(): void
    {
        $this->post(route('guest-requests.store'), $this->payload(['website' => 'http://spam.example']))
            ->assertRedirect(route('guest-requests.create'));

        $this->assertSame(0, Pengajuan::count());
    }

    public function test_pengiriman_dibatasi_per_menit(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->post(route('guest-requests.store'), $this->payload())->assertRedirect();
        }

        $this->post(route('guest-requests.store'), $this->payload())->assertStatus(429);
        $this->assertSame(20, Pengajuan::count());
    }

    public function test_admin_melihat_label_tanpa_login_dan_bisa_menyetujui(): void
    {
        $this->post(route('guest-requests.store'), $this->payload());

        $pengajuan = Pengajuan::sole();
        $detail = $pengajuan->details()->sole();
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)
            ->get(route('approvals.index'))
            ->assertOk()
            ->assertSee('Budi Santoso')
            ->assertSee('Tanpa Login');

        $this->actingAs($admin)
            ->get(route('approvals.show', $pengajuan))
            ->assertOk()
            ->assertSee('Pengajuan tanpa login.');

        $this->actingAs($admin)
            ->post(route('approvals.approve', $pengajuan), [
                'approved_quantity' => [$detail->id => 4],
            ])
            ->assertRedirect(route('approvals.index'));

        $this->assertSame('approved', $pengajuan->fresh()->status);
        $this->assertSame(6, $this->stock());
    }

    public function test_admin_bisa_menolak_pengajuan_tanpa_login(): void
    {
        $this->post(route('guest-requests.store'), $this->payload());

        $pengajuan = Pengajuan::sole();

        $this->actingAs($this->makeUser('admin'))
            ->post(route('approvals.reject', $pengajuan), [
                'rejection_reason' => 'data_tidak_lengkap',
                'approver_note' => 'Identitas tidak sesuai',
            ])
            ->assertRedirect();

        $this->assertSame('rejected', $pengajuan->fresh()->status);
        $this->assertSame(10, $this->stock());
    }

    public function test_dashboard_approver_menampilkan_pengajuan_tanpa_login(): void
    {
        $this->post(route('guest-requests.store'), $this->payload());

        $this->actingAs($this->makeUser('approver'))
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee(Pengajuan::sole()->request_number);
    }

    public function test_cek_status_dengan_nomor_pengajuan(): void
    {
        $this->post(route('guest-requests.store'), $this->payload());

        $number = Pengajuan::sole()->request_number;

        $this->get(route('guest-requests.status', ['number' => $number]))
            ->assertOk()
            ->assertSee('Menunggu persetujuan')
            ->assertSee('Kertas A4')
            ->assertDontSee('Budi Santoso');

        $this->get(route('guest-requests.status', ['number' => 'PGJ-00000000-9999']))
            ->assertOk()
            ->assertSee('tidak ditemukan');
    }

    public function test_cek_status_tidak_membuka_pengajuan_staff(): void
    {
        $staff = $this->makeUser('staff');

        $this->actingAs($staff)->post(route('staff.requests.store'), [
            'entity_id' => $this->entity->id,
            'warehouse_id' => $this->gudang->id,
            'items' => [['item_id' => $this->item->id, 'quantity' => 1]],
        ]);

        auth()->logout();

        $this->get(route('guest-requests.status', ['number' => Pengajuan::sole()->request_number]))
            ->assertOk()
            ->assertSee('tidak ditemukan');
    }

    public function test_export_laporan_pengajuan_menandai_pengajuan_tanpa_login(): void
    {
        $this->post(route('guest-requests.store'), $this->payload());

        $this->actingAs($this->makeUser('admin'))
            ->get(route('reports.requests'))
            ->assertOk()
            ->assertSee('Budi Santoso')
            ->assertSee('Tanpa Login');
    }

    private function makeItem(string $code, string $name, int $stock, ?Warehouse $warehouse = null, bool $active = true): Item
    {
        $item = Item::forceCreate([
            'category_id' => $this->item->category_id,
            'code' => $code,
            'name' => $name,
            'unit' => 'pcs',
            'type' => 'ATK',
            'minimum_stock' => 0,
            'current_stock' => $stock,
            'is_active' => $active,
        ]);

        ItemStock::forceCreate([
            'entity_id' => $this->entity->id,
            'warehouse_id' => ($warehouse ?? $this->gudang)->id,
            'item_id' => $item->id,
            'current_stock' => $stock,
            'minimum_stock' => 0,
        ]);

        return $item;
    }

    public function test_daftar_barang_hanya_yang_tersedia_tanpa_jumlah_stok(): void
    {
        $gudangLain = Warehouse::forceCreate(['code' => 'GB', 'name' => 'Gudang B', 'is_active' => true]);

        $this->makeItem('BRG-KOSONG', 'Barang Kosong', 0);
        $this->makeItem('BRG-OFF', 'Barang Nonaktif', 5, active: false);
        $this->makeItem('BRG-LAIN', 'Barang Gudang Lain', 5, $gudangLain);
        $pulpen = $this->makeItem('BRG-002', 'Pulpen', 3);

        $response = $this->getJson(route('guest-requests.items', [
            'entity_id' => $this->entity->id,
            'warehouse_id' => $this->gudang->id,
        ]))->assertOk();

        $this->assertSame(['Kertas A4', 'Pulpen'], collect($response->json('items'))->pluck('name')->all());
        $response->assertJsonPath('items.1', [
            'id' => $pulpen->id,
            'code' => 'BRG-002',
            'name' => 'Pulpen',
            'unit' => 'pcs',
            'category' => 'Kertas',
        ]);
        $this->assertStringNotContainsString('stock', $response->getContent());
    }

    public function test_daftar_barang_memvalidasi_lokasi(): void
    {
        $this->getJson(route('guest-requests.items'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['entity_id', 'warehouse_id']);
    }

    public function test_link_qr_memilih_perusahaan_dan_gudang_otomatis(): void
    {
        $this->get(route('guest-requests.create', ['entitas' => 'ENT1', 'gudang' => 'GA']))
            ->assertOk()
            ->assertSee('Lokasi dari QR')
            ->assertSee('<option value="' . $this->entity->id . '" selected', false)
            ->assertSee('<option value="' . $this->gudang->id . '" selected', false)
            ->assertSee(json_encode(route('guest-requests.items'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT), false);

        $this->get(route('guest-requests.create', ['entitas' => 'TIDAK-ADA', 'gudang' => 'GA']))
            ->assertOk()
            ->assertDontSee('Lokasi dari QR');
    }

    public function test_jumlah_melebihi_stok_ditolak_tanpa_menyebut_angka_stok(): void
    {
        $this->from(route('guest-requests.create'))
            ->post(route('guest-requests.store'), $this->payload([
                'items' => [['item_id' => $this->item->id, 'quantity' => 11]],
            ]))
            ->assertRedirect(route('guest-requests.create'))
            ->assertSessionHasErrors([
                'items.0.quantity' => 'Jumlah "Kertas A4" melebihi stok yang tersedia. Kurangi jumlahnya.',
            ]);

        $this->assertSame(0, Pengajuan::count());

        $this->post(route('guest-requests.store'), $this->payload([
            'items' => [['item_id' => $this->item->id, 'quantity' => 10]],
        ]))->assertSessionHasNoErrors();

        $this->assertSame(1, Pengajuan::count());
    }

    public function test_barang_kosong_atau_tanpa_stok_di_lokasi_ditolak(): void
    {
        $kosong = $this->makeItem('BRG-KOSONG', 'Barang Kosong', 0);
        $gudangLain = Warehouse::forceCreate(['code' => 'GB', 'name' => 'Gudang B', 'is_active' => true]);
        $lain = $this->makeItem('BRG-LAIN', 'Barang Gudang Lain', 5, $gudangLain);

        $this->post(route('guest-requests.store'), $this->payload([
            'items' => [
                ['item_id' => $kosong->id, 'quantity' => 1],
                ['item_id' => $lain->id, 'quantity' => 1],
            ],
        ]))->assertSessionHasErrors([
            'items.0.quantity' => '"Barang Kosong" sedang kosong di gudang ini.',
            'items.1.quantity' => '"Barang Gudang Lain" sedang kosong di gudang ini.',
        ]);

        $this->assertSame(0, Pengajuan::count());
    }

    public function test_admin_bisa_membuka_halaman_cetak_qr_gudang(): void
    {
        $tanpaStok = Entity::forceCreate(['code' => 'ENT2', 'name' => 'Entitas Dua', 'is_active' => true]);

        $this->actingAs($this->makeUser('admin'))
            ->get(route('warehouses.qr', $this->gudang))
            ->assertOk()
            ->assertSee('QR Ambil Barang')
            ->assertSee('Entitas Satu')
            ->assertDontSee($tanpaStok->name)
            ->assertSee(e(route('guest-requests.create', ['entitas' => 'ENT1', 'gudang' => 'GA'])), false);
    }

    public function test_qr_gudang_tanpa_stok_menampilkan_semua_perusahaan_aktif(): void
    {
        $kosong = Warehouse::forceCreate(['code' => 'GK', 'name' => 'Gudang Kosong', 'is_active' => true]);
        Entity::forceCreate(['code' => 'ENT2', 'name' => 'Entitas Dua', 'is_active' => true]);

        $this->actingAs($this->makeUser('admin'))
            ->get(route('warehouses.qr', $kosong))
            ->assertOk()
            ->assertSee('Entitas Satu')
            ->assertSee('Entitas Dua');
    }

    public function test_staff_dan_tamu_tidak_bisa_membuka_halaman_cetak_qr(): void
    {
        $this->get(route('warehouses.qr', $this->gudang))->assertRedirect(route('login'));

        $this->actingAs($this->makeUser('staff'))
            ->get(route('warehouses.qr', $this->gudang))
            ->assertForbidden();
    }

    public function test_daftar_gudang_menampilkan_tombol_cetak_qr(): void
    {
        $this->actingAs($this->makeUser('admin'))
            ->get(route('warehouses.index'))
            ->assertOk()
            ->assertSee(route('warehouses.qr', $this->gudang), false);
    }
    public function test_halaman_memakai_favicon_logo(): void
    {
        $this->get(route('guest-requests.create'))
            ->assertOk()
            ->assertSee(asset('favicon.ico') . '?v=', false)
            ->assertSee(asset('apple-touch-icon.png') . '?v=', false);

        $this->get(route('login'))->assertOk()->assertSee(asset('favicon-32.png') . '?v=', false);

        $this->assertGreaterThan(0, filesize(public_path('favicon.ico')));
    }
}
