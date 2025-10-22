package core

import (
	"bytes"
	"context"
	"os/exec"
	"time"
)

type BackupResult struct {
	Stdout, Stderr string
	Err            error
}

func run(ctx context.Context, script string, args ...string) BackupResult {
	var out, er bytes.Buffer
	cmd := exec.CommandContext(ctx, "python3", append([]string{script}, args...)...)
	cmd.Stdout, cmd.Stderr = &out, &er
	err := cmd.Run()
	return BackupResult{Stdout: out.String(), Stderr: er.String(), Err: err}
}
func RunWeekly(script string, timeout time.Duration) BackupResult {
	ctx, c := context.WithTimeout(context.Background(), timeout)
	defer c()
	return run(ctx, script, "--weekly")
}
func RunMonthly(script string, timeout time.Duration) BackupResult {
	ctx, c := context.WithTimeout(context.Background(), timeout)
	defer c()
	return run(ctx, script, "--monthly")
}
func RunRouterBackup(script string, routerID string, timeout time.Duration) BackupResult {
	ctx, c := context.WithTimeout(context.Background(), timeout)
	defer c()
	return run(ctx, script, routerID)
}
func RunRouterBackupWithScheduler(script string, routerID string, schedulerName string, timeout time.Duration) BackupResult {
	ctx, c := context.WithTimeout(context.Background(), timeout)
	defer c()
	return run(ctx, script, routerID, schedulerName)
}
