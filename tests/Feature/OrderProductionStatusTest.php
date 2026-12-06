<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OrderProductionStatusTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (
            DB::connection()->getDriverName() !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:'
        ) {
            $this->markTestSkipped('Tes hanya boleh dijalankan pada SQLite :memory:.');
        }

        $this->createTestSchema();
    }

    private function createTestSchema(): void
    {
        Schema::dropIfExists('activity_logs');
        Schema::dropIfExists('production_stages');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('users');

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('phone')->unique();
            $table->string('password');
            $table->string('role')->default('customer');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('created_via')->default('customer');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->string('customer_name');
            $table->string('customer_phone');
            $table->string('status')->default('DITERIMA');
            $table->unsignedBigInteger('total_price')->default(0);
            $table->string('notes')->nullable();
            $table->string('design_path')->nullable();
            $table->boolean('shirt_arrived')->default(false);
            $table->boolean('dtf_arrived')->default(false);
            $table->boolean('ready_to_press')->default(false);
            $table->timestamp('production_updated_at')->nullable();
            $table->unsignedBigInteger('production_updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('product_id')->nullable();
            $table->string('product_name');
            $table->string('material_name')->nullable();
            $table->string('color_name');
            $table->string('size_label');
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('unit_price');
        });

        Schema::create('production_stages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->string('stage');
            $table->unsignedTinyInteger('seq');
            $table->boolean('is_done')->default(false);
            $table->timestamp('done_at')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
        });

        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('actor_name');
            $table->string('action');
            $table->timestamp('created_at')->nullable();
        });
    }

    private function createStaffUser(string $role = 'admin'): User
    {
        $user = new User([
            'name'     => 'Staff Uji',
            'email'    => $role.'@gece.test',
            'phone'    => '081200000010',
            'password' => 'password123',
        ]);
        $user->role = $role;
        $user->is_active = true;
        $user->save();

        return $user;
    }

    private function createOrderWithStages(string $code, string $status = 'SEDANG_DIPROSES', array $doneStages = []): Order
    {
        $order = Order::create([
            'code'           => $code,
            'created_via'    => 'customer',
            'customer_name'  => 'Pelanggan Uji',
            'customer_phone' => '081200000099',
            'status'         => $status,
            'total_price'    => 100000,
        ]);

        $order->items()->create([
            'product_name'  => 'Kaos Custom',
            'material_name' => 'Cotton Combed 24s',
            'color_name'    => 'Hitam',
            'size_label'    => 'L',
            'quantity'      => 1,
            'unit_price'    => 100000,
        ]);

        foreach (Order::PRODUCTION_STAGES as $i => $stage) {
            $isDone = in_array($stage, $doneStages, true);
            $order->stages()->create([
                'stage'   => $stage,
                'seq'     => $i + 1,
                'is_done' => $isDone,
                'done_at' => $isDone ? now() : null,
            ]);
        }

        return $order;
    }

    public function test_each_active_stage_maps_to_expected_status_and_all_done_becomes_siap_diambil(): void
    {
        $admin = $this->createStaffUser('admin');
        $order = $this->createOrderWithStages('GEC-20261204-001', 'SEDANG_DIPROSES');

        // 1. Desain selesai -> aktif: PENGADAAN_BAJU -> SEDANG_DIPROSES
        $this->actingAs($admin)
            ->putJson("/api/orders/{$order->id}/production", [
                'stages' => [['stage' => 'DESAIN_MOCKUP', 'is_done' => true]],
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'SEDANG_DIPROSES');

        // 2. Pengadaan selesai -> aktif: CETAK_DTF_MATERIAL -> CETAK_DTF
        $this->actingAs($admin)
            ->putJson("/api/orders/{$order->id}/production", [
                'stages' => [['stage' => 'PENGADAAN_BAJU', 'is_done' => true]],
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'CETAK_DTF');

        // 3. Cetak DTF selesai -> aktif: PENYABLONAN -> PRESSING
        $this->actingAs($admin)
            ->putJson("/api/orders/{$order->id}/production", [
                'stages' => [['stage' => 'CETAK_DTF_MATERIAL', 'is_done' => true]],
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'PRESSING');

        // 4. Penyablonan selesai -> aktif: PEMERIKSAAN_QC -> PRESSING
        $this->actingAs($admin)
            ->putJson("/api/orders/{$order->id}/production", [
                'stages' => [['stage' => 'PENYABLONAN', 'is_done' => true]],
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'PRESSING');

        // 5. Kelima tahapan selesai -> SIAP_DIAMBIL
        $this->actingAs($admin)
            ->putJson("/api/orders/{$order->id}/production", [
                'stages' => [['stage' => 'PEMERIKSAAN_QC', 'is_done' => true]],
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'SIAP_DIAMBIL');
    }

    public function test_unchecking_last_stage_lowers_status_from_siap_diambil(): void
    {
        $admin = $this->createStaffUser('admin');
        $order = $this->createOrderWithStages(
            'GEC-20261204-002',
            'SIAP_DIAMBIL',
            Order::PRODUCTION_STAGES
        );

        $this->actingAs($admin)
            ->putJson("/api/orders/{$order->id}/production", [
                'stages' => [['stage' => 'PEMERIKSAAN_QC', 'is_done' => false]],
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'PRESSING');

        $this->actingAs($admin)
            ->putJson("/api/orders/{$order->id}/production", [
                'stages' => [
                    ['stage' => 'PENYABLONAN', 'is_done' => false],
                    ['stage' => 'CETAK_DTF_MATERIAL', 'is_done' => false],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'CETAK_DTF');
    }

    public function test_orders_index_includes_same_stages_progress_as_show(): void
    {
        $admin = $this->createStaffUser('admin');
        $order = $this->createOrderWithStages(
            'GEC-20261204-003',
            'PRESSING',
            ['DESAIN_MOCKUP', 'PENGADAAN_BAJU', 'CETAK_DTF_MATERIAL']
        );

        $indexResponse = $this->actingAs($admin)
            ->getJson('/api/orders')
            ->assertOk();

        $showResponse = $this->actingAs($admin)
            ->getJson("/api/orders/{$order->id}")
            ->assertOk();

        $listOrder = collect($indexResponse->json('data.data'))->firstWhere('id', $order->id);
        $detailOrder = $showResponse->json('data');

        $this->assertNotNull($listOrder);
        $this->assertArrayHasKey('stages', $listOrder);
        $this->assertCount(5, $listOrder['stages']);
        $this->assertSame($detailOrder['stages'], $listOrder['stages']);

        $doneCount = collect($listOrder['stages'])->where('is_done', 1)->count();
        $this->assertSame(3, $doneCount);
    }

    public function test_recalculate_status_command_dry_run_and_apply_ignores_final_statuses(): void
    {
        $allDone = $this->createOrderWithStages('GEC-20261202-001', 'PRESSING', Order::PRODUCTION_STAGES);
        $inProgressZero = $this->createOrderWithStages('GEC-20261203-001', 'SEDANG_DIPROSES', []);
        $receivedZero = $this->createOrderWithStages('GEC-20261203-002', 'DITERIMA', []);
        $finished = $this->createOrderWithStages('GEC-20261203-003', 'SELESAI', ['DESAIN_MOCKUP']);
        $cancelled = $this->createOrderWithStages('GEC-20261203-004', 'DIBATALKAN', ['DESAIN_MOCKUP']);

        $this->artisan('orders:recalculate-status', ['--dry-run' => true])
            ->expectsOutputToContain('GEC-20261202-001: PRESSING -> SIAP_DIAMBIL')
            ->assertExitCode(0);

        $this->assertSame('PRESSING', $allDone->fresh()->status);

        $this->artisan('orders:recalculate-status')
            ->expectsOutputToContain('GEC-20261202-001: PRESSING -> SIAP_DIAMBIL')
            ->assertExitCode(0);

        $this->assertSame('SIAP_DIAMBIL', $allDone->fresh()->status);
        $this->assertSame('SEDANG_DIPROSES', $inProgressZero->fresh()->status);
        $this->assertSame('DITERIMA', $receivedZero->fresh()->status);
        $this->assertSame('SELESAI', $finished->fresh()->status);
        $this->assertSame('DIBATALKAN', $cancelled->fresh()->status);
    }
}
