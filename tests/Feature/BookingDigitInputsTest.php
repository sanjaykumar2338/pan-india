<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookingDigitInputsTest extends TestCase
{
    use RefreshDatabase;

    public function test_booking_form_limits_sender_and_receiver_digits(): void
    {
        $agent = User::factory()->create(['role' => 'agent', 'status' => 'active']);
        $html = $this->actingAs($agent)->get(route('agent.book-parcel'))->assertOk()->getContent();

        foreach (['sender_mobile', 'recipient_mobile'] as $name) {
            $this->assertSame(1, preg_match('/<input[^>]*name="'.preg_quote($name, '/').'"[^>]*>/', $html, $match));
            $this->assertStringContainsString('maxlength="10"', $match[0]);
            $this->assertStringContainsString('pattern="[6-9][0-9]{9}"', $match[0]);
            $this->assertStringContainsString('data-digit-limit="10"', $match[0]);
        }

        $this->assertSame(2, preg_match_all('/<input[^>]*name="destination_pincode"[^>]*>/', $html, $matches));
        foreach ($matches[0] as $input) {
            $this->assertStringContainsString('maxlength="6"', $input);
            $this->assertStringContainsString('pattern="[1-9][0-9]{5}"', $input);
            $this->assertStringContainsString('data-digit-limit="6"', $input);
        }
    }

    public function test_booking_rejects_overlength_digits_even_if_the_browser_limit_is_bypassed(): void
    {
        $agent = User::factory()->create(['role' => 'agent', 'status' => 'active']);
        $this->actingAs($agent)->post(route('agent.book-parcel.quote'), [
            'destination_pincode' => '1100011',
            'weight_grams' => 500,
            'length_cm' => 10,
            'width_cm' => 10,
            'height_cm' => 10,
        ])->assertSessionHasErrors('destination_pincode');

        $this->actingAs($agent)->post(route('agent.book-parcel.store'), [
            'idempotency_key' => '11111111-1111-4111-8111-111111111111',
            'sender_name' => 'Sender',
            'sender_mobile' => '98765432101',
            'recipient_name' => 'Receiver',
            'recipient_mobile' => '98765432102',
            'destination_address' => 'Receiver Road',
            'destination_pincode' => '1100011',
            'weight_grams' => 500,
            'length_cm' => 10,
            'width_cm' => 10,
            'height_cm' => 10,
            'seller_gst_tin' => '24ABCDE1234F1Z5',
            'hsn_code' => '6109',
            'product_description' => 'Shirt',
            'invoice_reference' => 'INV-1',
            'package_value_rupees' => 500,
        ])->assertSessionHasErrors(['sender_mobile', 'recipient_mobile', 'destination_pincode']);
    }
}
