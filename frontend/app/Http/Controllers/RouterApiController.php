<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Router;
use App\Support\Crypto;
use Illuminate\Support\Facades\Log;

class RouterApiController extends Controller
{
    /**
     * Return router details for backup script. Only accessible from localhost.
     */
    public function getRouter(Request $request, $id)
    {
        // Only allow requests from localhost for security
        $clientIp = $request->ip();
        if (!in_array($clientIp, ['127.0.0.1', '::1', 'localhost'])) {
            Log::warning("Blocked non-local request to /api/router/{$id} from {$clientIp}");
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $router = Router::find($id);
        if (!$router) {
            return response()->json(null, 404);
        }

        // Decrypt password safely
        $password = null;
        try {
            if ($router->password_enc) {
                // Debug: log password details
                Log::debug("Attempting to decrypt router {$router->id} password", [
                    'password_enc_length' => strlen($router->password_enc),
                    'password_enc_type' => gettype($router->password_enc),
                    'password_enc_first_20' => substr($router->password_enc, 0, 20)
                ]);
                
                $password = Crypto::decrypt($router->password_enc);
                Log::info("Successfully decrypted router {$router->id} password");
            }
        } catch (\Exception $e) {
            Log::error("Failed to decrypt router {$router->id} password: " . $e->getMessage());
            // For debugging, let's try to get raw password if decryption fails
            if ($router->password_enc) {
                Log::info("Raw password_enc length: " . strlen($router->password_enc));
                Log::info("Raw password_enc (first 50 chars): " . substr($router->password_enc, 0, 50));
            }
        }

        return response()->json([
            'id' => $router->id,
            'hostname' => $router->hostname,
            'host' => $router->host,
            'username' => $router->username,
            'password' => $password,
            'ros_api_port' => $router->ros_api_port,
            'ros_use_tls' => (bool) $router->ros_use_tls,
        ]);
    }
}
