<?php
namespace Database\Seeders;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use App\Models\User;

class OperatorSeeder extends Seeder {
  public function run(): void {
    User::firstOrCreate(
      ['email' => 'operator@gias.co.id'], 
      [
        'name' => 'Operator',
        'password' => Hash::make('Operator@123'),
        'role' => 'operator'
      ]
    );
    
    echo "Operator user created: operator@gias.co.id / Operator@123\n";
  }
}