<?php

namespace App\Console\Commands;

use App\Enums\ApplicationDeploymentStatus;
use App\Models\ApplicationDeploymentQueue;
use App\Models\ApplicationSetting;
use Cron\CronExpression;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

class DispatchScheduledDeployments extends Command
{
    protected $signature = 'deployments:dispatch-scheduled';

    protected $description = 'Queue scheduled deployments for applications that do not require manual migrations';

    public function handle(): int
    {
        $settings = instanceSettings();
        $timezone = $settings->instance_timezone ?: config('app.timezone');
        if (validate_timezone($timezone) === false) {
            $timezone = config('app.timezone');
        }

        $now = Carbon::now($timezone);

        $candidates = ApplicationSetting::query()
            ->with('application.destination.server')
            ->where('scheduled_deploy_enabled', true)
            ->whereNotNull('scheduled_deploy_cron')
            ->get();

        foreach ($candidates as $appSettings) {
            $application = $appSettings->application;
            if (! $application) {
                continue;
            }

            if ($appSettings->requires_manual_migration) {
                Log::warning('Skipped scheduled deployment because application requires manual migration or index run', [
                    'application_uuid' => $application->uuid,
                    'application_name' => $application->name,
                ]);

                continue;
            }

            $cron = trim((string) $appSettings->scheduled_deploy_cron);
            if ($cron === '' || ! validate_cron_expression($cron)) {
                continue;
            }

            try {
                $expression = new CronExpression($cron);
                if (! $expression->isDue($now, $timezone)) {
                    continue;
                }
            } catch (\Throwable $e) {
                Log::warning('Invalid scheduled_deploy_cron expression', [
                    'application_uuid' => $application->uuid,
                    'cron' => $cron,
                    'error' => $e->getMessage(),
                ]);

                continue;
            }

            $alreadyRunning = ApplicationDeploymentQueue::query()
                ->where('application_id', $application->id)
                ->whereIn('status', [
                    ApplicationDeploymentStatus::QUEUED->value,
                    ApplicationDeploymentStatus::IN_PROGRESS->value,
                ])
                ->exists();

            if ($alreadyRunning) {
                continue;
            }

            queue_application_deployment(
                application: $application,
                deployment_uuid: new_public_id(),
                no_questions_asked: true,
            );
        }

        return self::SUCCESS;
    }
}
