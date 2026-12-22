<?php

use App\Mail\DeploymentFailed;
use Illuminate\Support\Facades\Mail;

test('it emails the configured addresses with the end of the deployment log', function () {
    Mail::fake();
    config(['deploy.failure_notify_emails' => ['one@example.com', 'two@example.com']]);
    $log = tempnam(sys_get_temp_dir(), 'deploy');
    file_put_contents($log, collect(range(1, 100))->map(fn (int $n) => "line {$n}")->push("\e[31mnpm ERR!\e[0m")->implode("\n"));

    $this->artisan('deploy:notify-failure', ['--release' => '20261222010101', '--branch' => 'qa', '--commit' => 'abc123', '--log-file' => $log])
        ->assertSuccessful();

    Mail::assertSent(DeploymentFailed::class, function (DeploymentFailed $mail) {
        $mail->assertSeeInHtml('abc123')->assertSeeInHtml('20261222010101')->assertSeeInHtml('npm ERR!')
            ->assertSeeInHtml('line 100')->assertDontSeeInHtml('line 20<')->assertDontSeeInHtml('[31m')
            ->assertSeeInHtml('running the previous release');

        return collect($mail->to)->pluck('address')->all() === ['one@example.com', 'two@example.com'];
    });

    unlink($log);
});

test('it says so when the rollback failed and the site was left in maintenance mode', function () {
    Mail::fake();
    config(['deploy.failure_notify_emails' => ['one@example.com']]);

    $this->artisan('deploy:notify-failure', ['--site-down' => true, '--log-file' => '/nonexistent'])->assertSuccessful();

    Mail::assertSent(DeploymentFailed::class, function (DeploymentFailed $mail) {
        $mail->assertSeeInHtml('still in maintenance mode');

        return $mail->hasSubject(config('mail.test.subject.prefix').'URGENT: Deployment to '.config('app.name').' failed and the site is down');
    });
});

test('it fails without sending when no address is configured', function () {
    Mail::fake();
    config(['deploy.failure_notify_emails' => []]);

    $this->artisan('deploy:notify-failure')->assertFailed();

    Mail::assertNothingSent();
});
