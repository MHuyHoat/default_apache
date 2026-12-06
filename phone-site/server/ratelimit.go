package main

import (
	"net"
	"net/http"
	"strings"
	"sync"
	"time"
)

// rateLimiter là cửa sổ trượt đơn giản trong bộ nhớ, đủ cho 1 điện thoại.
type rateLimiter struct {
	mu      sync.Mutex
	window  time.Duration
	limit   int
	entries map[string][]time.Time
	lastGC  time.Time
}

func newRateLimiter(limit int, window time.Duration) *rateLimiter {
	return &rateLimiter{limit: limit, window: window, entries: map[string][]time.Time{}}
}

// Allow trả false khi vượt ngưỡng trong cửa sổ.
func (l *rateLimiter) Allow(key string, now time.Time) bool {
	if l.limit <= 0 {
		return true
	}
	l.mu.Lock()
	defer l.mu.Unlock()

	cutoff := now.Add(-l.window)
	list := l.entries[key]
	keep := list[:0]
	for _, t := range list {
		if t.After(cutoff) {
			keep = append(keep, t)
		}
	}
	if len(keep) >= l.limit {
		l.entries[key] = keep
		return false
	}
	l.entries[key] = append(keep, now)

	if now.Sub(l.lastGC) > 10*l.window {
		l.lastGC = now
		for k, v := range l.entries {
			if len(v) == 0 || v[len(v)-1].Before(cutoff) {
				delete(l.entries, k)
			}
		}
	}
	return true
}

// clientIP lấy IP thật khi đứng sau Cloudflare Tunnel.
// Chỉ tin header khi TRUST_PROXY=true, nếu không mọi request đều 127.0.0.1.
func (a *App) clientIP(r *http.Request) string {
	if a.cfg.TrustProxy {
		if v := strings.TrimSpace(r.Header.Get("CF-Connecting-IP")); v != "" {
			return v
		}
		if v := r.Header.Get("X-Forwarded-For"); v != "" {
			first, _, _ := strings.Cut(v, ",")
			if ip := strings.TrimSpace(first); ip != "" {
				return ip
			}
		}
		if v := strings.TrimSpace(r.Header.Get("X-Real-IP")); v != "" {
			return v
		}
	}
	host, _, err := net.SplitHostPort(r.RemoteAddr)
	if err != nil {
		return r.RemoteAddr
	}
	return host
}
