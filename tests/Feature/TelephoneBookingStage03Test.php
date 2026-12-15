<?php

namespace Tests\Feature;

use App\Models\AppointmentSlot;
use App\Models\BranchIntegration;
use App\Models\CommerceBookingIntent;
use App\Models\Role;
use App\Models\TelephonePaymentAttempt;
use App\Models\User;

class TelephoneBookingStage03Test extends TelephoneBookingStage01Test
{
    private function hold(): array
    {
        [$centre, $branch, $other, $cat, $topic, $counselor, $slot] = $this->fixture();
        $base = '/api/v1/centres/'.$centre->id.'/telephone';
        $body = ['branch_id'=>$branch->id,'category_id'=>$cat,'topic_id'=>$topic,
            'counselor_id'=>$counselor->id,'slot_id'=>$slot->id,'wordpress_user_id'=>'wp-stage03-owner',
            'first_name'=>'مراجع','last_name'=>'آزمایشی','phone'=>'09121112233'];
        $id = $this->signedPost($base.'/holds', $body, 'stage03-hold-test-00001')->assertCreated()->json('booking.id');
        return [$centre, $branch, $other, $topic, $counselor, $slot, $id, $base];
    }

    public function test_portal_keeps_historical_identity_and_blocks_other_account(): void
    {
        [$centre, , , , , , $id, $base] = $this->hold();
        $this->signedGet($base.'/portal?wordpress_user_id=wp-stage03-owner')->assertOk()
            ->assertJsonCount(1,'data')->assertJsonPath('data.0.booking_id',$id)
            ->assertJsonPath('data.0.can_cancel',true);
        $this->signedGet($base.'/portal?wordpress_user_id=another-account')->assertOk()->assertJsonCount(0,'data');
        $this->signedPost($base.'/portal/'.$id.'/cancel', ['wordpress_user_id'=>'another-account'],
            'stage03-invalid-owner-00001')->assertNotFound();
    }

    public function test_move_releases_original_slot_and_cancel_releases_new_slot(): void
    {
        [$centre, $branch, , $topic, $counselor, $slot, $id, $base] = $this->hold();
        $start=$slot->starts_at->copy()->addHour();
        $target=AppointmentSlot::create(['centre_id'=>$centre->id,'branch_id'=>$branch->id,
            'topic_id'=>$topic,'counselor_id'=>$counselor->id,'slot_date'=>$start->toDateString(),
            'starts_at'=>$start,'ends_at'=>$start->copy()->addMinutes(45),'mode'=>'phone',
            'capacity'=>1,'booked_count'=>0,'status'=>'available']);
        $this->signedPost($base.'/portal/'.$id.'/reschedule',
            ['wordpress_user_id'=>'wp-stage03-owner','slot_id'=>$target->id],
            'stage03-reschedule-00001')->assertOk();
        $this->assertSame(0,(int)$slot->fresh()->booked_count);
        $this->assertSame(1,(int)$target->fresh()->booked_count);
        $this->assertSame($target->id,(int)CommerceBookingIntent::where('public_id',$id)->firstOrFail()->slot_id);
        $this->signedPost($base.'/portal/'.$id.'/cancel',['wordpress_user_id'=>'wp-stage03-owner'],
            'stage03-cancel-00001')->assertOk();
        $this->assertSame(0,(int)$target->fresh()->booked_count);
    }

    public function test_bank_attempt_disables_portal_mutations(): void
    {
        [$centre, $branch, , , , $slot, $id, $base] = $this->hold();
        $intent=CommerceBookingIntent::where('public_id',$id)->firstOrFail();
        $config=BranchIntegration::create(['centre_id'=>$centre->id,'branch_id'=>$branch->id,
            'category'=>'payment','driver'=>'zarinpal','is_active'=>true,
            'secret_payload'=>['merchant_id'=>'11111111-1111-4111-8111-111111111111']]);
        TelephonePaymentAttempt::create(['public_id'=>'00000000-0000-4000-8000-000000000003',
            'centre_id'=>$centre->id,'branch_id'=>$branch->id,'intent_id'=>$intent->id,
            'appointment_id'=>$intent->appointment_id,'integration_id'=>$config->id,
            'merchant_snapshot'=>'11111111-1111-4111-8111-111111111111',
            'gateway'=>'zarinpal','status'=>'pending','amount_rial'=>$intent->amount,
            'return_url'=>'https://wordpress.example.test/']);
        $this->signedGet($base.'/portal?wordpress_user_id=wp-stage03-owner')->assertOk()
            ->assertJsonPath('data.0.can_cancel',false)->assertJsonPath('data.0.can_reschedule',false);
        $this->signedPost($base.'/portal/'.$id.'/cancel',['wordpress_user_id'=>'wp-stage03-owner'],
            'stage03-bank-cancel-00001')->assertStatus(409);
        $this->signedPost($base.'/portal/'.$id.'/reschedule',
            ['wordpress_user_id'=>'wp-stage03-owner','slot_id'=>$slot->id],
            'stage03-bank-move-00001')->assertStatus(409);
    }

    public function test_branch_limited_desk_rejects_other_branch_and_exports_only_allowed_rows(): void
    {
        [$centre, $branch, $other] = $this->hold();
        $manager = User::where('centre_id',$centre->id)->where('role','manager')->whereHas('roleAssignments',
            fn ($q) => $q->where('branch_id',$branch->id))->firstOrFail();
        $this->actingAs($manager);
        $url='/centres/'.$centre->id.'/telephone-desk';
        $this->get($url.'?branch_id='.$other->id)->assertForbidden();
        $this->get($url.'?branch_id='.$branch->id)->assertOk()->assertSee('نوبت‌های تلفنی');
        $this->get($url.'/export?branch_id='.$other->id)->assertForbidden();
    }
}
