<?php

namespace Tests\Feature;

use App\Models\AgentProfile;
use App\Models\CourierProvider;
use App\Models\InwardParcel;
use App\Models\ParcelHandover;
use App\Models\PickupRequest;
use App\Models\Shipment;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Documents\BarcodeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ParcelDocumentsTest extends TestCase
{
    use RefreshDatabase;

    private function setupData(): array
    {
        $agent = User::factory()->create(['role' => 'agent', 'status' => 'active']);
        AgentProfile::create(['user_id' => $agent->id, 'shop_name' => 'North Shop', 'shop_address' => 'Shop Road', 'city' => 'Delhi', 'state' => 'Delhi', 'pincode' => '110001']);
        $provider = CourierProvider::create(['code' => 'delhivery', 'name' => 'Delhivery One', 'enabled' => true, 'api_token' => 'fake-token', 'environment' => 'sandbox']);
        $pickup = PickupRequest::create(['user_id' => $agent->id, 'courier_provider_id' => $provider->id, 'reference' => 'PUR-LOCAL-1', 'status' => 'scheduled', 'requested_date' => now()->toDateString(), 'requested_time' => '10:00', 'package_count' => 2, 'external_id' => 'PUR-EXT-1', 'active_key' => 'location:1']);
        foreach (['1234567890123', '1234567890124'] as $i => $awb) {
            Shipment::create(['user_id' => $agent->id, 'courier_provider_id' => $provider->id, 'reference' => 'ORDER-'.($i + 1), 'direction' => 'outward', 'status' => 'booked', 'tracking_number' => $awb, 'sender_name' => 'Sender', 'sender_mobile' => '9876543210', 'recipient_name' => 'Receiver', 'recipient_mobile' => '9876543211', 'destination_address' => 'Receiver Road', 'destination_pincode' => '400001', 'weight_grams' => 500, 'quoted_amount_paise' => 15000, 'commission_paise' => 5000]);
        }

        return [$agent, $provider, $pickup];
    }

    public function test_inward_scans_filters_status_and_duplicate_prevention(): void
    {
        [$agent] = $this->setupData();
        $data = ['awb' => 'abc123456', 'sender_name' => 'Alice', 'receiver_name' => 'Bob', 'weight_grams' => 400, 'received_date' => now()->toDateString()];
        $this->actingAs($agent)->post(route('agent.inward.store'), $data)->assertRedirect();
        $this->assertSame('ABC123456', InwardParcel::first()->awb);
        $this->post(route('agent.inward.store'), $data)->assertSessionHasErrors('awb');
        $this->assertSame(1, InwardParcel::count());
        $this->get(route('agent.inward', ['q' => 'ABC123456', 'status' => 'received']))->assertOk()->assertSee('Alice');
        $this->patch(route('agent.inward.status', InwardParcel::first()), ['status' => 'sorted'])->assertRedirect();
        $this->assertSame('sorted', InwardParcel::first()->status);
    }

    public function test_bulk_handover_is_atomic_and_rejects_duplicate_scans(): void
    {
        [$agent,$provider,$pickup] = $this->setupData();
        $this->actingAs($agent)->post(route('agent.outward.store'), ['pickup_request_id' => $pickup->id, 'awbs' => "1234567890123\n1234567890123"])->assertSessionHasErrors();
        $this->assertSame(0, ParcelHandover::count());
        $this->post(route('agent.outward.store'), ['pickup_request_id' => $pickup->id, 'awbs' => '1234567890123,1234567890124'])->assertRedirect();
        $this->assertSame(2, ParcelHandover::count());
        $this->post(route('agent.outward.store'), ['pickup_request_id' => $pickup->id, 'awbs' => '1234567890123'])->assertSessionHasErrors();
        $this->assertSame(2, ParcelHandover::count());
    }

    public function test_receipts_and_manifest_are_pdf_and_retail_price_does_not_change_wallet(): void
    {
        [$agent,$provider,$pickup] = $this->setupData();
        $shipment = Shipment::first();
        $before = WalletTransaction::count();
        $this->actingAs($agent)->patch(route('agent.shipments.retail', $shipment), ['retail_rupees' => 249])->assertRedirect();
        $this->assertSame(24900, (int) $shipment->fresh()->retail_charge_paise);
        $this->assertSame(15000, (int) $shipment->fresh()->quoted_amount_paise);
        $this->assertSame($before, WalletTransaction::count());
        foreach (['thermal', 'a4'] as $layout) {
            $response = $this->get(route('agent.receipts.download', $shipment).'?layout='.$layout)->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF-', $response->getContent());
        }
        $this->post(route('agent.outward.store'), ['pickup_request_id' => $pickup->id, 'awbs' => '1234567890123'])->assertRedirect();
        $manifest = $this->get(route('agent.manifests.download', $pickup))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $manifest->getContent());
    }

    public function test_labels_require_confirmed_awbs_and_support_thermal_and_a4_bulk_layouts(): void
    {
        [$agent] = $this->setupData();
        $ids = Shipment::pluck('id')->all();
        Http::fake(function ($request) {
            $awb = $request->data()['wbns'];

            return Http::response(['packages_found' => 1, 'packages' => [['waybill' => $awb, 'sort_code' => 'DEL/01']]]);
        });
        $this->actingAs($agent);
        foreach (['thermal', 'a4_2', 'a4_4'] as $layout) {
            $response = $this->post(route('agent.labels.bulk'), ['ids' => $ids, 'layout' => $layout])->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF-', $response->getContent());
        }
        $barcode = app(BarcodeService::class)->dataUri('1234567890123');
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $barcode);
        $this->assertStringContainsString('<rect', base64_decode(substr($barcode, strlen('data:image/svg+xml;base64,'))));
        Http::assertSentCount(6);
    }

    public function test_label_rejects_unknown_awb_and_agents_cannot_access_other_records(): void
    {
        [$agent, , $pickup] = $this->setupData();
        $other = User::factory()->create(['role' => 'agent', 'status' => 'active']);
        $shipment = Shipment::first();
        $this->actingAs($other)->get(route('agent.labels.download', $shipment))->assertForbidden();
        $this->get(route('agent.receipts.download', $shipment))->assertForbidden();
        $this->get(route('agent.manifests.download', $pickup))->assertForbidden();
        $this->post(route('agent.labels.bulk'), ['ids' => [$shipment->id], 'layout' => 'thermal'])->assertNotFound();
        $this->actingAs($agent);
        Http::fake(['*packing_slip*' => Http::response(['packages_found' => 0, 'packages' => []])]);
        $this->get(route('agent.labels.download', $shipment))->assertSessionHasErrors();
    }
}
