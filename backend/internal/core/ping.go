package core

import (
	"context"
	"net"
	"strconv"
	"time"

	"mikrodash-backend/internal/db"
)

type PingConfig struct{ IntervalSec, DownAfter int }
type Pinger struct {
	repo  *db.Repo
	crypt *Crypto
	cfg   PingConfig
}

func NewPinger(repo *db.Repo, crypt *Crypto, cfg PingConfig) *Pinger {
	return &Pinger{repo, crypt, cfg}
}
func (p *Pinger) Run() {
	if p.repo == nil {
		return
	} // aman kalau DB belum siap
	ticker := time.NewTicker(time.Duration(p.cfg.IntervalSec) * time.Second)
	defer ticker.Stop()
	fail := map[uint64]int{}
	for {
		<-ticker.C
		routers, err := p.repo.ListRouters()
		if err != nil {
			continue
		}
		for _, r := range routers {
			ctx, cancel := context.WithTimeout(context.Background(), 2*time.Second)
			ok := pingOnce(ctx, r.Host, r.RosPort)
			cancel()
			now := time.Now()
			if ok {
				fail[r.ID] = 0
				_ = p.repo.UpdatePing(r.ID, "UP", &now)
			} else {
				fail[r.ID]++
				status := "UP"
				if fail[r.ID] >= p.cfg.DownAfter {
					status = "DOWN"
				}
				_ = p.repo.UpdatePing(r.ID, status, nil)
			}
		}
	}
}
func pingOnce(ctx context.Context, host string, port int) bool {
	d := net.Dialer{Timeout: 1200 * time.Millisecond}
	addr := net.JoinHostPort(host, strconv.Itoa(port))
	conn, err := d.DialContext(ctx, "tcp", addr)
	if err != nil {
		return false
	}
	_ = conn.Close()
	return true
}
