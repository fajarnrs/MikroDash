#!/usr/bin/env python3
"""
Helper module untuk decrypt password dari Laravel
"""

import base64
import os

def decrypt_password(encrypted_data, key_base64):
    """
    Decrypt password using same method as Laravel Crypto class
    """
    try:
        import cryptography.hazmat.primitives.ciphers.aead as aead
        
        # Decode key
        key = base64.b64decode(key_base64)
        if len(key) != 32:
            raise ValueError("Invalid key length")
        
        # Decode ciphertext
        ciphertext = base64.b64decode(encrypted_data)
        
        # Extract nonce, cipher, and tag
        nonce = ciphertext[:12]
        tag = ciphertext[-16:]
        cipher = ciphertext[12:-16]
        
        # Decrypt using AES-GCM
        aesgcm = aead.AESGCM(key)
        plaintext = aesgcm.decrypt(nonce, cipher + tag, None)
        
        return plaintext.decode('utf-8')
        
    except Exception as e:
        print(f"Decryption failed: {e}")
        return None

class Crypto:
    @staticmethod
    def decrypt(encrypted_data):
        """Decrypt using Laravel's APP_ENC_KEY_BASE64"""
        # Get encryption key from environment or Laravel .env
        key_base64 = os.getenv('APP_ENC_KEY_BASE64')
        
        if not key_base64:
            # Try to read from Laravel .env file
            env_path = '/opt/mikro-dash/mikrodash-dashboard/.env'
            try:
                with open(env_path, 'r') as f:
                    for line in f:
                        if line.startswith('APP_ENC_KEY_BASE64='):
                            key_base64 = line.split('=', 1)[1].strip()
                            break
            except:
                pass
        
        if not key_base64:
            print("APP_ENC_KEY_BASE64 not found")
            return None
            
        return decrypt_password(encrypted_data, key_base64)