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

class ScanBarcodeRequestTest extends TestCase
{
    use RefreshDatabase;

    private Entity $entity;
    private Warehouse $gudangA;
    private Warehouse $gudangB;
    private Item $item;

    protected function setUp(): void
    {
        parent::setUp();

        $this->entity = Entity::forceCreate(['code' => 'ENT1', 'name' => 'Entitas Satu', 'is_active' => true]);
        $this->gudangA = Warehouse::forceCreate(['code' => 'GA', 'name' => 'Gudang A', 'is_active' => true]);
        $this->gudangB = Warehouse::forceCreate(['code' => 'GB', 'name' => 'Gudang B', 'is_active' => true]);

        $category = Category::forceCreate(['name' => 'Kertas']);

        $this->item = Item::forceCreate([
            'category_id' => $category->id,
            'code' => 'BRG-001',
            'name' => 'Kertas A4',
            'unit' => 'rim',
            'type' => 'ATK',
            'minimum_stock' => 1,
            'current_stock' => 7,
            'is_active' => true,
        ]);

        ItemStock::forceCreate([
            'entity_id' => $this->entity->id,
            'warehouse_id' => $this->gudangA->id,
            'item_id' => $this->item->id,
            'current_stock' => 7,
            'minimum_stock' => 1,
        ]);
    }

    private function makeUser(string $role, ?Warehouse $warehouse = null): User
    {
        return User::forceCreate([
            'name' => ucfirst($role),
            'email' => $role . uniqid() . '@test.local',
            'password' => bcrypt('password'),
            'email_verified_at' => now(),
            'role' => $role,
            'is_active' => true,
            'entity_id' => $role === 'super_admin' ? null : $this->entity->id,
            'warehouse_id' => $warehouse?->id,
        ]);
    }

    private function lookupUrl(string $code, ?Warehouse $warehouse = null): string
    {
        return route('staff.requests.scan.lookup', [
            'code' => $code,
            'entity_id' => $this->entity->id,
            'warehouse_id' => ($warehouse ?? $this->gudangA)->id,
        ]);
    }

    public function test_staff_bisa_membuka_halaman_scan(): void
    {
        $this->actingAs($this->makeUser('staff', $this->gudangA))
            ->get(route('staff.requests.scan'))
            ->assertOk()
            ->assertSee('Scan Barcode Barang')
            ->assertSee('Mulai Scan Kamera')
            ->assertSee(route('staff.requests.store'), false);
    }

    public function test_hanya_staff_yang_bisa_membuka_halaman_scan(): void
    {
        foreach (['admin', 'approver'] as $role) {
            $this->actingAs($this->makeUser($role, $this->gudangA))
                ->get(route('staff.requests.scan'))
                ->assertForbidden();
        }

        auth()->logout();

        $this->get(route('staff.requests.scan'))->assertRedirect(route('login'));
    }

    public function test_lookup_mengembalikan_barang_dan_stok_lokasi(): void
    {
        $this->actingAs($this->makeUser('staff', $this->gudangA))
            ->getJson($this->lookupUrl('BRG-001'))
            ->assertOk()
            ->assertExactJson([
                'id' => $this->item->id,
                'code' => 'BRG-001',
                'name' => 'Kertas A4',
                'unit' => 'rim',
                'category' => 'Kertas',
                'stock' => 7,
            ]);
    }

    public function test_lookup_mengabaikan_spasi_di_sekitar_kode(): void
    {
        $this->actingAs($this->makeUser('staff', $this->gudangA))
            ->getJson($this->lookupUrl('  BRG-001 '))
            ->assertOk()
            ->assertJsonPath('id', $this->item->id);
    }

    public function test_lookup_kode_tidak_dikenal_atau_barang_nonaktif_404(): void
    {
        $staff = $this->makeUser('staff', $this->gudangA);

        $this->actingAs($staff)
            ->getJson($this->lookupUrl('TIDAK-ADA'))
            ->assertNotFound()
            ->assertJsonPath('message', 'Barang dengan kode "TIDAK-ADA" tidak ditemukan atau sudah nonaktif.');

        $this->item->update(['is_active' => false]);

        $this->actingAs($staff)
            ->getJson($this->lookupUrl('BRG-001'))
            ->assertNotFound();
    }

    public function test_lookup_barang_tanpa_baris_stok_di_lokasi_stok_nol(): void
    {
        $staff = $this->makeUser('staff');
        $staff->warehouses()->sync([$this->gudangA->id, $this->gudangB->id]);

        $this->actingAs($staff)
            ->getJson($this->lookupUrl('BRG-001', $this->gudangB))
            ->assertOk()
            ->assertJsonPath('stock', 0);
    }

    public function test_lookup_ditolak_untuk_gudang_di_luar_akses(): void
    {
        $this->actingAs($this->makeUser('staff', $this->gudangA))
            ->getJson($this->lookupUrl('BRG-001', $this->gudangB))
            ->assertForbidden();
    }

    public function test_lookup_memvalidasi_input(): void
    {
        $this->actingAs($this->makeUser('staff', $this->gudangA))
            ->getJson(route('staff.requests.scan.lookup'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code', 'entity_id', 'warehouse_id']);
    }

    public function test_hasil_scan_dikirim_menjadi_pengajuan_pending_tanpa_memotong_stok(): void
    {
        $staff = $this->makeUser('staff', $this->gudangA);

        $this->actingAs($staff)
            ->from(route('staff.requests.scan'))
            ->post(route('staff.requests.store'), [
                'entity_id' => $this->entity->id,
                'warehouse_id' => $this->gudangA->id,
                'note' => 'Ambil via scan',
                'items' => [
                    ['item_id' => $this->item->id, 'quantity' => 3, 'note' => 'Untuk printer'],
                ],
            ])
            ->assertRedirect(route('staff.requests.index'));

        $pengajuan = Pengajuan::with('details')->sole();

        $this->assertSame('stock', $pengajuan->request_type);
        $this->assertSame('pending', $pengajuan->status);
        $this->assertSame($staff->id, $pengajuan->user_id);
        $this->assertSame(3, (int) $pengajuan->details->first()->quantity);

        $this->assertSame(7, (int) ItemStock::where('item_id', $this->item->id)
            ->where('warehouse_id', $this->gudangA->id)
            ->value('current_stock'));
    }

    public function test_keranjang_dipulihkan_saat_validasi_gagal(): void
    {
        $staff = $this->makeUser('staff', $this->gudangA);

        $this->actingAs($staff)
            ->from(route('staff.requests.scan'))
            ->post(route('staff.requests.store'), [
                'entity_id' => '',
                'warehouse_id' => $this->gudangA->id,
                'items' => [
                    ['item_id' => $this->item->id, 'quantity' => 4, 'note' => ''],
                ],
            ])
            ->assertRedirect(route('staff.requests.scan'));

        $this->actingAs($staff)
            ->get(route('staff.requests.scan'))
            ->assertOk()
            ->assertSee('Entitas wajib dipilih.')
            ->assertSee('"code":"BRG-001"', false)
            ->assertSee('"quantity":4', false);
    }

    public function test_menu_scan_tampil_untuk_staff(): void
    {
        $this->actingAs($this->makeUser('staff', $this->gudangA))
            ->get(route('staff.requests.index'))
            ->assertOk()
            ->assertSee(route('staff.requests.scan'), false);
    }
}
