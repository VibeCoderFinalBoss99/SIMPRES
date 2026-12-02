<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Daftar nama yang panjang dibagi per halaman (15 pegawai per halaman). */
class PaginationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_rekap_dan_roster_dibagi_per_halaman(): void
    {
        User::where('role', 'pegawai')->update(['is_active' => false, 'work_type' => 'shift']);
        $location = $this->makeLocation();
        User::factory()->count(17)->create(['work_location_id' => $location->id, 'work_type' => 'non_shift']);
        $this->actingAs($this->makeAdmin());

        $page1 = $this->get('/admin/rekap?jenis=non_shift')->assertOk()->assertSee('Menampilkan 1-15 dari 17');
        $this->assertCount(15, $page1->viewData('rows'));
        $this->assertCount(2, $this->get('/admin/rekap?jenis=non_shift&page=2')->assertOk()->viewData('rows'));

        $this->get('/admin/jadwal')->assertOk()->assertSee('Menampilkan 1-15 dari 17');
        $this->assertCount(2, $this->get('/admin/jadwal?halaman=2')->assertOk()->viewData('weekEmployees'));
    }
}
