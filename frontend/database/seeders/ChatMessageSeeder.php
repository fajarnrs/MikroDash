<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\ChatMessage;
use Carbon\Carbon;

class ChatMessageSeeder extends Seeder
{
    public function run()
    {
        // Sample chat messages dari monitoring group
        $messages = [
            [
                'message_id' => '1001',
                'chat_id' => '-1001234567890',
                'from_user' => 'Monitoring Bot',
                'username' => 'monitoring_bot',
                'message_text' => 'INTERNET BLKP CIKANDE SUDAH UP',
                'message_type' => 'text',
                'timestamp' => Carbon::now()->subMinutes(10),
                'is_bot_message' => true,
            ],
            [
                'message_id' => '1002',
                'chat_id' => '-1001234567890',
                'from_user' => 'Monitoring Bot',
                'username' => 'monitoring_bot',
                'message_text' => 'INTERNET/VPN BLKP BATAM SUDAH UP',
                'message_type' => 'text',
                'timestamp' => Carbon::now()->subMinutes(15),
                'is_bot_message' => true,
            ],
            [
                'message_id' => '1003',
                'chat_id' => '-1001234567890',
                'from_user' => 'Admin IT',
                'username' => 'admin_it',
                'message_text' => 'Router GIAS-CIREBON sedang maintenance, akan selesai dalam 30 menit',
                'message_type' => 'text',
                'timestamp' => Carbon::now()->subMinutes(25),
                'is_bot_message' => false,
            ],
            [
                'message_id' => '1004',
                'chat_id' => '-1001234567890',
                'from_user' => 'Monitoring Bot',
                'username' => 'monitoring_bot',
                'message_text' => 'Backup dan upload selesai! - File: 20251015130.rar - Backup waktu: 15-10-2025 21:30',
                'message_type' => 'text',
                'timestamp' => Carbon::now()->subHours(2),
                'is_bot_message' => true,
            ],
            [
                'message_id' => '1005',
                'chat_id' => '-1001234567890',
                'from_user' => 'Tech Support',
                'username' => 'tech_support',
                'message_text' => 'Semua router status normal, monitoring berjalan lancar 👍',
                'message_type' => 'text',
                'timestamp' => Carbon::now()->subHours(1),
                'is_bot_message' => false,
            ],
        ];

        foreach ($messages as $message) {
            ChatMessage::create($message);
        }
    }
}