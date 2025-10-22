package api

import (
	"fmt"
	"mikrodash-backend/internal/core"
	"mikrodash-backend/internal/db"
	"os"
	"strconv"
	"time"

	"github.com/gin-gonic/gin"
)

func AttachRoutes(r *gin.RouterGroup, repo *db.Repo, crypt *core.Crypto) {
	r.GET("/routers", func(c *gin.Context) {
		if repo == nil {
			c.JSON(200, gin.H{"note": "repo nil; set DB_DSN env for full features"})
			return
		}
		rr, err := repo.ListRouters()
		if err != nil {
			c.JSON(500, gin.H{"error": err.Error()})
			return
		}
		c.JSON(200, rr)
	})
	type createReq struct {
		Hostname, Host, Username, Password string
		RosPort                            int
		RosTLS                             bool
	}
	r.POST("/routers", func(c *gin.Context) {
		if repo == nil || crypt == nil {
			c.JSON(500, gin.H{"error": "repo/crypt unavailable"})
			return
		}
		var in createReq
		if err := c.ShouldBindJSON(&in); err != nil {
			c.JSON(400, gin.H{"error": err.Error()})
			return
		}
		enc, err := crypt.Encrypt([]byte(in.Password))
		if err != nil {
			c.JSON(500, gin.H{"error": err.Error()})
			return
		}
		id, err := repo.CreateRouter(in.Hostname, in.Host, in.Username, enc, in.RosPort, in.RosTLS)
		if err != nil {
			c.JSON(500, gin.H{"error": err.Error()})
			return
		}
		c.JSON(201, gin.H{"id": id})
	})
	r.GET("/routers/:id/overview", func(c *gin.Context) {
		if repo == nil || crypt == nil {
			c.JSON(500, gin.H{"error": "repo/crypt unavailable"})
			return
		}
		id, _ := strconv.ParseUint(c.Param("id"), 10, 64)
		rt, err := repo.GetRouterByID(id)
		if err != nil {
			c.JSON(500, gin.H{"error": err.Error()})
			return
		}
		pw, err := crypt.Decrypt(rt.PasswordEnc)
		if err != nil {
			c.JSON(500, gin.H{"error": err.Error()})
			return
		}
		ros := core.ROSClient{Host: rt.Host, Port: rt.RosPort, User: rt.Username, Password: string(pw), UseTLS: rt.RosUseTLS, Timeout: 3 * time.Second}
		res, resErr := ros.GetResource()
		hl, hlErr := ros.GetHealth()
		t1, t1Err := ros.MonitorTrafficOnce("ether1")

		result := gin.H{"resource": res, "health": hl, "ether1": t1}
		if resErr != nil || hlErr != nil || t1Err != nil {
			result["debug"] = gin.H{
				"resource_error": fmt.Sprintf("%v", resErr),
				"health_error":   fmt.Sprintf("%v", hlErr),
				"traffic_error":  fmt.Sprintf("%v", t1Err),
				"router_info": gin.H{
					"host": rt.Host,
					"port": rt.RosPort,
					"user": rt.Username,
				},
			}
		}
		c.JSON(200, result)
	})
	r.GET("/routers/:id/interfaces", func(c *gin.Context) {
		if repo == nil || crypt == nil {
			c.JSON(500, gin.H{"error": "repo/crypt unavailable"})
			return
		}
		id, _ := strconv.ParseUint(c.Param("id"), 10, 64)
		rt, err := repo.GetRouterByID(id)
		if err != nil {
			c.JSON(500, gin.H{"error": err.Error()})
			return
		}
		pw, err := crypt.Decrypt(rt.PasswordEnc)
		if err != nil {
			c.JSON(500, gin.H{"error": err.Error()})
			return
		}
		ros := core.ROSClient{Host: rt.Host, Port: rt.RosPort, User: rt.Username, Password: string(pw), UseTLS: rt.RosUseTLS, Timeout: 3 * time.Second}
		ifs, err := ros.ListInterfaces()
		if err != nil {
			c.JSON(500, gin.H{"error": err.Error()})
			return
		}
		act := make([]core.InterfaceRow, 0, len(ifs))
		for _, f := range ifs {
			if f.Running && !f.Disabled {
				act = append(act, f)
			}
		}
		c.JSON(200, gin.H{"active": act, "all": ifs})
	})
	r.GET("/routers/:id/if/:name/traffic", func(c *gin.Context) {
		if repo == nil || crypt == nil {
			c.JSON(500, gin.H{"error": "repo/crypt unavailable"})
			return
		}
		id, _ := strconv.ParseUint(c.Param("id"), 10, 64)
		name := c.Param("name")
		rt, err := repo.GetRouterByID(id)
		if err != nil {
			c.JSON(500, gin.H{"error": err.Error()})
			return
		}
		pw, err := crypt.Decrypt(rt.PasswordEnc)
		if err != nil {
			c.JSON(500, gin.H{"error": err.Error()})
			return
		}
		ros := core.ROSClient{Host: rt.Host, Port: rt.RosPort, User: rt.Username, Password: string(pw), UseTLS: rt.RosUseTLS, Timeout: 3 * time.Second}
		tr, err := ros.MonitorTrafficOnce(name)
		if err != nil {
			c.JSON(500, gin.H{"error": err.Error()})
			return
		}
		c.JSON(200, tr)
	})
	r.POST("/backup/run", func(c *gin.Context) {
		res := core.RunWeekly(os.Getenv("PY_BACKUP_PATH"), 30*time.Minute)
		c.JSON(200, gin.H{"success": res.Err == nil, "stdout": res.Stdout, "stderr": res.Stderr})
	})
	r.POST("/backup/archive", func(c *gin.Context) {
		res := core.RunMonthly(os.Getenv("PY_BACKUP_PATH"), 30*time.Minute)
		c.JSON(200, gin.H{"success": res.Err == nil, "stdout": res.Stdout, "stderr": res.Stderr})
	})
	r.POST("/backup/router/:id", func(c *gin.Context) {
		if repo == nil {
			c.JSON(500, gin.H{"error": "repo unavailable"})
			return
		}
		id, err := strconv.ParseUint(c.Param("id"), 10, 64)
		if err != nil {
			c.JSON(400, gin.H{"error": "invalid router id"})
			return
		}
		// Verify router exists
		_, err = repo.GetRouterByID(id)
		if err != nil {
			c.JSON(404, gin.H{"error": "router not found"})
			return
		}

		// Parse request body for scheduler info (optional)
		type BackupRequest struct {
			SchedulerName string `json:"scheduler_name"`
			ScheduleID    int    `json:"schedule_id"`
		}
		var req BackupRequest
		c.ShouldBindJSON(&req)

		// Run backup for specific router with or without scheduler
		var res core.BackupResult
		if req.SchedulerName != "" {
			res = core.RunRouterBackupWithScheduler(os.Getenv("PY_BACKUP_PATH"), strconv.FormatUint(id, 10), req.SchedulerName, 5*time.Minute)
		} else {
			res = core.RunRouterBackup(os.Getenv("PY_BACKUP_PATH"), strconv.FormatUint(id, 10), 5*time.Minute)
		}
		c.JSON(200, gin.H{"success": res.Err == nil, "stdout": res.Stdout, "stderr": res.Stderr})
	})
}
