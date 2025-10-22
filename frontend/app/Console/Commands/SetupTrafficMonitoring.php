<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class SetupTrafficMonitoring extends Command
{
    protected $signature = 'traffic:setup {--method=scheduler : Setup method: scheduler or cron}';
    protected $description = 'Setup automatic traffic monitoring (scheduler or cron)';

    public function handle()
    {
        $method = $this->option('method');

        $this->info('🚀 Setting up MikroTik Traffic Monitoring...');
        $this->newLine();

        // Create log directories
        $this->createLogDirectories();

        if ($method === 'cron') {
            $this->setupCronMethod();
        } else {
            $this->setupSchedulerMethod();
        }

        $this->newLine();
        $this->info('✅ Traffic monitoring setup completed!');
        $this->testConnection();
    }

    private function createLogDirectories()
    {
        $logPath = storage_path('logs');
        
        if (!File::exists($logPath)) {
            File::makeDirectory($logPath, 0755, true);
            $this->info("📁 Created logs directory: {$logPath}");
        }
    }

    private function setupSchedulerMethod()
    {
        $this->info('📅 Setting up Laravel Scheduler method...');
        
        // Test scheduler
        $this->info('Testing scheduler...');
        $this->call('schedule:test');
        
        $this->newLine();
        $this->warn('⚠️  To complete Laravel Scheduler setup, add this to your crontab:');
        $this->line('* * * * * cd ' . base_path() . ' && php artisan schedule:run >> /dev/null 2>&1');
        $this->newLine();
        
        $this->info('Or run the auto-setup script:');
        $this->line('sudo ./setup-cron.sh');
        $this->newLine();
        
        $this->info('📋 Scheduled tasks:');
        $this->line('  • Traffic collection: Every 5 minutes');
        $this->line('  • Data cleanup: Daily at 2 AM');
        $this->line('  • Auto-generate: Hourly');
    }

    private function setupCronMethod()
    {
        $this->info('⏰ Setting up direct cron method...');
        
        $cronScript = base_path('setup-cron.sh');
        
        if (File::exists($cronScript)) {
            $this->info('Running auto-setup script...');
            
            if ($this->confirm('Run automatic cron setup? (requires sudo)')) {
                $result = shell_exec("sudo {$cronScript} 2>&1");
                $this->line($result);
            } else {
                $this->warn('Manual setup required. Run: sudo ./setup-cron.sh');
            }
        } else {
            $this->error('Setup script not found. Please run from dashboard root directory.');
        }
    }

    private function testConnection()
    {
        $this->info('🧪 Testing system...');
        
        // Test Go API connection
        $goApiUrl = env('GO_API_URL', 'http://localhost:8081/api/v1');
        $this->line("Testing Go API connection to: {$goApiUrl}");
        
        try {
            $context = stream_context_create([
                'http' => [
                    'timeout' => 5,
                    'method' => 'GET'
                ]
            ]);
            
            $result = @file_get_contents($goApiUrl . '/routers', false, $context);
            
            if ($result !== false) {
                $this->info('✅ Go API connection successful');
            } else {
                $this->warn('⚠️  Go API connection failed - check if Go API is running');
            }
        } catch (\Exception $e) {
            $this->warn('⚠️  Go API test failed: ' . $e->getMessage());
        }
        
        // Test database
        try {
            \DB::connection()->getPdo();
            $this->info('✅ Database connection successful');
        } catch (\Exception $e) {
            $this->error('❌ Database connection failed: ' . $e->getMessage());
        }
        
        // Test commands
        $this->line('Testing commands...');
        $this->call('traffic:schedule-live-collection', [], $this->getOutput());
    }
}
