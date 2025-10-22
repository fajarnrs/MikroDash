package db

import (
	"database/sql"
	_ "github.com/jackc/pgx/v5/stdlib"
	"time"
)

type Router struct {
	ID                       uint64
	Hostname, Host, Username string
	PasswordEnc              []byte
	RosPort                  int
	RosUseTLS                bool
	Status                   string
	LastPing                 sql.NullTime
}
type Repo struct{ db *sql.DB }

func NewRepo(dsn string) (*Repo, error) {
	if dsn == "" {
		return &Repo{db: nil}, nil
	} // aman kalau DB_DSN belum di-set
	db, err := sql.Open("pgx", dsn)
	if err != nil {
		return nil, err
	}
	return &Repo{db: db}, nil
}
func (r *Repo) ListRouters() ([]Router, error) {
	if r.db == nil {
		return []Router{}, nil
	}
	rows, err := r.db.Query(`SELECT id, hostname, host, username, password_enc, ros_api_port, ros_use_tls, status, last_ping_at FROM routers`)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := make([]Router, 0)
	for rows.Next() {
		var x Router
		if err := rows.Scan(&x.ID, &x.Hostname, &x.Host, &x.Username, &x.PasswordEnc, &x.RosPort, &x.RosUseTLS, &x.Status, &x.LastPing); err != nil {
			return nil, err
		}
		out = append(out, x)
	}
	return out, nil
}
func (r *Repo) GetRouterByID(id uint64) (Router, error) {
	var x Router
	if r.db == nil {
		return x, sql.ErrConnDone
	}
	err := r.db.QueryRow(`SELECT id, hostname, host, username, password_enc, ros_api_port, ros_use_tls, status, last_ping_at FROM routers WHERE id=$1`, id).
		Scan(&x.ID, &x.Hostname, &x.Host, &x.Username, &x.PasswordEnc, &x.RosPort, &x.RosUseTLS, &x.Status, &x.LastPing)
	return x, err
}
func (r *Repo) CreateRouter(hostname, host, username string, passwordEnc []byte, rosPort int, rosUseTLS bool) (uint64, error) {
	if r.db == nil {
		return 0, sql.ErrConnDone
	}
	var id uint64
	err := r.db.QueryRow(`INSERT INTO routers (hostname, host, username, password_enc, ros_api_port, ros_use_tls, status, created_at, updated_at)
    VALUES ($1,$2,$3,$4,$5,$6,'UNKNOWN', NOW(), NOW()) RETURNING id`,
		hostname, host, username, passwordEnc, rosPort, rosUseTLS).Scan(&id)
	return id, err
}
func (r *Repo) UpdatePing(id uint64, status string, last *time.Time) error {
	if r.db == nil {
		return nil
	}
	if last != nil {
		_, err := r.db.Exec(`UPDATE routers SET status=$1, last_ping_at=$2, updated_at=NOW() WHERE id=$3`, status, *last, id)
		return err
	}
	_, err := r.db.Exec(`UPDATE routers SET status=$1, updated_at=NOW() WHERE id=$2`, status, id)
	return err
}
