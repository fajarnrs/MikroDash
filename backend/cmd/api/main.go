package main

import (
	"log"
	"mikrodash-backend/internal/api"
	"mikrodash-backend/internal/core"
	"mikrodash-backend/internal/db"
	"os"

	"github.com/gin-gonic/gin"
)

func main() {
	dsn := os.Getenv("DB_DSN")
	keyB64 := os.Getenv("APP_ENC_KEY_BASE64")
	repo, err := db.NewRepo(dsn)
	if err != nil {
		log.Println("DB:", err)
	}
	crypt, err := core.NewCryptoFromB64(keyB64)
	if err != nil {
		log.Println("Crypto:", err)
	}
	if repo == nil || crypt == nil {
		log.Println("WARN: repo/crypt nil, API will still start but endpoints may fail")
	}
	pinger := core.NewPinger(repo, crypt, core.PingConfig{IntervalSec: 5, DownAfter: 6})
	go pinger.Run()
	r := gin.Default()

	// Add CORS middleware
	r.Use(func(c *gin.Context) {
		c.Header("Access-Control-Allow-Origin", "*")
		c.Header("Access-Control-Allow-Methods", "GET, POST, PUT, DELETE, OPTIONS")
		c.Header("Access-Control-Allow-Headers", "Origin, Content-Type, Content-Length, Accept-Encoding, X-CSRF-Token, Authorization")

		if c.Request.Method == "OPTIONS" {
			c.AbortWithStatus(204)
			return
		}

		c.Next()
	})

	v1 := r.Group("/api/v1")
	api.AttachRoutes(v1, repo, crypt)
	addr := os.Getenv("API_ADDR")
	if addr == "" {
		addr = ":8081"
	}
	log.Println("Go API listening on", addr)
	if err := r.Run(addr); err != nil {
		log.Println("GIN:", err)
	}
}
