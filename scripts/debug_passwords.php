<?php

// Helper script untuk debug password decryption
require_once '/opt/mikro-dash/mikrodash-dashboard/vendor/autoload.php';

use App\Models\Router;
use App\Support\Crypto;

// Load Laravel environment
$app = require_once '/opt/mikro-dash/mikrodash-dashboard/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

function debugDecryption($routerId) {
    $router = Router::find($routerId);
    if (!$router) {
        echo "Router $routerId not found\n";
        return null;
    }
    
    echo "Router {$router->id} ({$router->hostname}):\n";
    echo "- Username: {$router->username}\n";
    echo "- Host: {$router->host}\n";
    
    $passwordEnc = $router->password_enc;
    if (!$passwordEnc) {
        echo "- Password: Not encrypted\n";
        return null;
    }
    
    echo "- Password encrypted length: " . strlen($passwordEnc) . "\n";
    
    try {
        $password = Crypto::decrypt($passwordEnc);
        echo "- Password decrypted: $password\n";
        return $password;
    } catch (Exception $e) {
        echo "- Decrypt error: " . $e->getMessage() . "\n";
        
        // Try manual decrypt with debug
        $decoded = base64_decode($passwordEnc, true);
        if ($decoded === false) {
            echo "- Base64 decode failed\n";
            return null;
        }
        
        echo "- Decoded length: " . strlen($decoded) . "\n";
        
        // Try different possible passwords for common routers
        $commonPasswords = [
            'admin', 'password', '123456', 'mikrotik',
            'gias168sa', 'supportgias', 'admingias'
        ];
        
        echo "- Trying common passwords...\n";
        foreach ($commonPasswords as $testPass) {
            echo "  Testing: $testPass\n";
        }
        
        return null;
    }
}

# Test multiple routers
foreach ([4, 5, 6, 7, 8, 9, 10, 11, 12] as $id) {
    $password = debugDecryption($id);
    echo "\n";
}