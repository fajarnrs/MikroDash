<?php
namespace Database\Seeders;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use App\Models\User;
class FilamentAdminSeeder extends Seeder {
  public function run(): void {
    $email = env('ADMIN_EMAIL','admin@example.com');
    $pass  = env('ADMIN_PASS','Admin@12345');
    $name  = env('ADMIN_NAME','Admin');
    User::firstOrCreate(['email'=>$email], ['name'=>$name,'password'=>Hash::make($pass), 'role'=>'admin']);
  }
}
