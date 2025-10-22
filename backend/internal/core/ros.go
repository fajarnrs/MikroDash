package core
import ("crypto/tls";"fmt";"strconv";"strings";"time";routeros "github.com/go-routeros/routeros/v3")
type ROSClient struct{ Host string; Port int; User string; Password string; UseTLS bool; Timeout time.Duration }
func (c *ROSClient) dial() (*routeros.Client, error) {
  addr := fmt.Sprintf("%s:%d", c.Host, c.Port)
  if c.UseTLS { return routeros.DialTLS(addr, c.User, c.Password, &tls.Config{InsecureSkipVerify: true}) }
  return routeros.Dial(addr, c.User, c.Password)
}
type ResourceInfo struct{ CPULoad int `json:"cpu_pct"`; TotalMem,FreeMem uint64; Uptime string; MemUsedPct int `json:"mem_used_pct"` }
type HealthInfo struct{ TemperatureC *float64; VoltageV *float64; FanRPM *int }
type InterfaceRow struct{ Name,Type string; Running,Disabled bool }
type Traffic struct{ RxBps, TxBps uint64 }
func (c *ROSClient) GetResource() (*ResourceInfo, error) {
  cl, err := c.dial(); if err != nil { return nil, err }; defer cl.Close()
  re, err := cl.Run("/system/resource/print"); if err != nil || len(re.Re)==0 { return nil, err }
  m := re.Re[0].Map; cpu,_ := strconv.Atoi(m["cpu-load"]); tm,_ := strconv.ParseUint(m["total-memory"],10,64); fm,_ := strconv.ParseUint(m["free-memory"],10,64)
  used := 0; if tm>0 { used = int((tm-fm)*100/tm) }
  return &ResourceInfo{CPULoad:cpu, TotalMem:tm, FreeMem:fm, Uptime:m["uptime"], MemUsedPct:used}, nil
}
func (c *ROSClient) GetHealth() (*HealthInfo, error) {
  cl, err := c.dial(); if err != nil { return nil, err }; defer cl.Close()
  re, err := cl.Run("/system/health/print"); if err != nil || len(re.Re)==0 { return &HealthInfo{}, nil }
  h := &HealthInfo{}; for _, e := range re.Re { for k,v := range e.Map {
    kl := strings.ToLower(k)
    if strings.Contains(kl,"temperature") { if f,er := strconv.ParseFloat(v,64); er==nil { h.TemperatureC=&f } }
    if strings.Contains(kl,"voltage")     { if f,er := strconv.ParseFloat(v,64); er==nil { h.VoltageV=&f } }
    if strings.Contains(kl,"fan") && strings.Contains(kl,"rpm") { if i,er := strconv.Atoi(v); er==nil { h.FanRPM=&i } }
  } }
  return h,nil
}
func (c *ROSClient) ListInterfaces() ([]InterfaceRow, error) {
  cl, err := c.dial(); if err != nil { return nil, err }; defer cl.Close()
  re, err := cl.Run("/interface/print"); if err != nil { return nil, err }
  out := make([]InterfaceRow,0,len(re.Re)); for _, e := range re.Re { m := e.Map
    out = append(out, InterfaceRow{Name:m["name"], Type:m["type"], Running: m["running"]=="true", Disabled: m["disabled"]=="true"})
  } ; return out,nil
}
func (c *ROSClient) MonitorTrafficOnce(ifName string) (*Traffic, error) {
  cl, err := c.dial(); if err != nil { return nil, err }; defer cl.Close()
  re, err := cl.RunArgs([]string{"/interface/monitor-traffic","=interface="+ifName,"=once=true"}); if err != nil || len(re.Re)==0 { return &Traffic{}, err }
  m := re.Re[0].Map; rx,_ := strconv.ParseUint(m["rx-bits-per-second"],10,64); tx,_ := strconv.ParseUint(m["tx-bits-per-second"],10,64)
  return &Traffic{RxBps:rx, TxBps:tx}, nil
}
