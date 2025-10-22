package core

import (
	"crypto/aes"
	"crypto/cipher"
	"crypto/rand"
	"encoding/base64"
	"errors"
	"io"
)

type Crypto struct{ key []byte }

func NewCryptoFromB64(b64 string) (*Crypto, error) {
	if b64 == "" {
		return &Crypto{key: make([]byte, 32)}, nil
	}
	k, err := base64.StdEncoding.DecodeString(b64)
	if err != nil {
		return nil, err
	}
	if len(k) != 32 {
		return nil, errors.New("key must be 32 bytes")
	}
	return &Crypto{key: k}, nil
}
func (c *Crypto) Encrypt(plain []byte) ([]byte, error) {
	block, _ := aes.NewCipher(c.key)
	aesgcm, _ := cipher.NewGCM(block)
	nonce := make([]byte, aesgcm.NonceSize())
	if _, err := io.ReadFull(rand.Reader, nonce); err != nil {
		return nil, err
	}
	ct := aesgcm.Seal(nil, nonce, plain, nil)
	return append(nonce, ct...), nil
}
func (c *Crypto) Decrypt(ciphertext []byte) ([]byte, error) {
	raw := ciphertext
	if dec, err := base64.StdEncoding.DecodeString(string(ciphertext)); err == nil {
		raw = dec
	}
	block, _ := aes.NewCipher(c.key)
	aesgcm, _ := cipher.NewGCM(block)
	ns := aesgcm.NonceSize()
	if len(raw) < ns {
		return nil, errors.New("ciphertext too short")
	}
	nonce, ct := raw[:ns], raw[ns:]
	return aesgcm.Open(nil, nonce, ct, nil)
}
