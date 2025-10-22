<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\ChatSource;
use App\Models\User;

class ChatSourceSeeder extends Seeder
{
    public function run()
    {
        $user = User::first(); // Get first user
        
        if (!$user) {
            // Create default user if none exists
            $user = User::create([
                'name' => 'Admin',
                'email' => 'admin@example.com',
                'password' => bcrypt('password'),
                'role' => 'admin'
            ]);
        }
        
        $chatSources = [
            [
                'name' => 'Tim Monitoring IT',
                'type' => 'telegram',
                'chat_id' => '-1001234567890',
                'description' => 'Group chat untuk monitoring network dan server',
                'user_id' => $user->id,
                'is_active' => true,
            ],
            [
                'name' => 'Support WhatsApp Group',
                'type' => 'whatsapp',
                'chat_id' => '1234567890-1234567890@g.us',
                'description' => 'Group WhatsApp untuk customer support',
                'user_id' => $user->id,
                'is_active' => true,
            ],
            [
                'name' => 'Manual Chat Entries',
                'type' => 'manual',
                'description' => 'Manual input untuk pesan-pesan penting',
                'user_id' => $user->id,
                'is_active' => true,
            ],
        ];

        foreach ($chatSources as $source) {
            ChatSource::create($source);
        }
        
        // Update existing chat messages to link to first chat source
        \App\Models\ChatMessage::whereNull('chat_source_id')
            ->update(['chat_source_id' => 1]);
    }
}