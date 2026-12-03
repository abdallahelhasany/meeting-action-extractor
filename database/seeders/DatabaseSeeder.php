<?php

namespace Database\Seeders;

use App\Actions\CreateMeeting;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(CreateMeeting $create): void
    {
        $user = User::firstOrCreate(
            ['email' => 'demo@example.com'],
            ['name' => 'Demo User', 'password' => 'password'],
        );

        if ($user->meetings()->exists()) {
            return;
        }

        $create->handle($user, [
            'title' => 'Checkout redesign sync',
            'meeting_date' => '2026-12-02',
            'participants' => 'Sara Ahmed, Omar Khaled, Mona Said',
            'transcript' => <<<'TXT'
[10:00] Sara Ahmed: Thanks everyone for joining. Let's go through the checkout redesign.
[10:01] Omar Khaled: I'll send the updated API spec to the mobile team by Friday.
[10:02] Sara Ahmed: Mona, can you review the payment copy before next Tuesday?
[10:03] Mona Said: Sure, I'll have the copy reviewed by Monday.
[10:04] Sara Ahmed: Should we offer cash on delivery in the first release?
[10:05] Omar Khaled: Yes. We decided to go with card payments only for launch.
[10:06] Sara Ahmed: We need to update the pricing page before the launch.
[10:07] Mona Said: Who is going to own the refund policy wording?
[10:08] Omar Khaled: Not sure yet, we still need to figure out who signs off on refunds.
[10:09] Sara Ahmed: Omar will set up the staging environment by end of next week.
[10:10] Mona Said: Agreed, the launch date moves to the first week of January.
[10:11] Sara Ahmed: I'll book the follow-up meeting tomorrow.
TXT,
        ]);

        $create->handle($user, [
            'title' => 'اجتماع متابعة المشروع',
            'meeting_date' => '2026-12-02',
            'participants' => 'منى, أحمد, سارة',
            'transcript' => <<<'TXT'
منى: صباح الخير، نبدأ بمراجعة التقدم.
أحمد: أنا هبعت التقرير الأسبوعي بكرة.
منى: سارة هتجهز العرض التقديمي الأسبوع الجاي.
سارة: تمام، هظبط الشرائح قبل يوم الخميس.
منى: قررنا نأجل الإطلاق لحد ما نخلص الاختبارات.
أحمد: مين هيتكلم مع العميل عن التعديلات؟
منى: لازم نراجع الميزانية قبل نهاية الشهر.
TXT,
        ]);
    }
}
