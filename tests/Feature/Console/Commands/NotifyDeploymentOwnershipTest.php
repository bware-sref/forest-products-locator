<?php

use App\Mail\DeploymentOwnershipFixed;
use Illuminate\Support\Facades\Mail;

test('it emails the configured addresses with the paths whose owner was fixed', function () {
    Mail::fake();
    config(['deploy.failure_notify_emails' => ['one@example.com', 'two@example.com']]);
    $list = tempnam(sys_get_temp_dir(), 'deploy');
    file_put_contents($list, "/srv/www/htdocs/site/storage/framework/views/a.php\n/srv/www/htdocs/site/releases/1/public/build\n");

    $this->artisan('deploy:notify-ownership', ['--release' => '20261223010101', '--branch' => 'develop', '--commit' => 'abc123', '--owner' => 'fpn:fpn', '--file-list' => $list])
        ->assertSuccessful();

    Mail::assertSent(DeploymentOwnershipFixed::class, function (DeploymentOwnershipFixed $mail) {
        $mail->assertSeeInHtml('abc123')->assertSeeInHtml('20261223010101')->assertSeeInHtml('fpn:fpn')
            ->assertSeeInHtml('storage/framework/views/a.php')->assertSeeInHtml('2 paths')->assertSeeInHtml('The paths:');

        return $mail->hasSubject(config('mail.test.subject.prefix').'Deployment to '.config('app.name').' had to fix file ownership')
            && collect($mail->to)->pluck('address')->all() === ['one@example.com', 'two@example.com'];
    });

    unlink($list);
});

test('it lists only the first 100 paths but counts them all', function () {
    Mail::fake();
    config(['deploy.failure_notify_emails' => ['one@example.com']]);
    $list = tempnam(sys_get_temp_dir(), 'deploy');
    file_put_contents($list, collect(range(1, 150))->map(fn (int $n) => "/srv/site/file-{$n}")->implode("\n"));

    $this->artisan('deploy:notify-ownership', ['--file-list' => $list])->assertSuccessful();

    Mail::assertSent(DeploymentOwnershipFixed::class, function (DeploymentOwnershipFixed $mail) {
        $mail->assertSeeInHtml('150 paths')->assertSeeInHtml('The first 100:')
            ->assertSeeInHtml('/srv/site/file-100')->assertDontSeeInHtml('/srv/site/file-101');

        return true;
    });

    unlink($list);
});

test('it fails without sending when no address is configured', function () {
    Mail::fake();
    config(['deploy.failure_notify_emails' => []]);

    $this->artisan('deploy:notify-ownership')->assertFailed();

    Mail::assertNothingSent();
});
