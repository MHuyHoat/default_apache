package main

import (
	"fmt"
	"io"
	"log"
	"os"
	"path/filepath"
	"sync"
)

// rotatingWriter ghi log ra stdout và tệp, tự xoay vòng theo kích thước.
// Không phụ thuộc thư viện ngoài để chạy được trong chroot tối giản.
type rotatingWriter struct {
	mu       sync.Mutex
	path     string
	maxBytes int64
	file     *os.File
	size     int64
	stdout   io.Writer
}

func newRotatingWriter(path string, maxBytes int64, stdout io.Writer) (*rotatingWriter, error) {
	if err := os.MkdirAll(filepath.Dir(path), 0o700); err != nil {
		return nil, err
	}
	w := &rotatingWriter{path: path, maxBytes: maxBytes, stdout: stdout}
	if err := w.open(); err != nil {
		return nil, err
	}
	return w, nil
}

func (w *rotatingWriter) open() error {
	f, err := os.OpenFile(w.path, os.O_CREATE|os.O_WRONLY|os.O_APPEND, 0o600)
	if err != nil {
		return err
	}
	st, err := f.Stat()
	if err != nil {
		f.Close()
		return err
	}
	w.file = f
	w.size = st.Size()
	return nil
}

func (w *rotatingWriter) Write(p []byte) (int, error) {
	w.mu.Lock()
	defer w.mu.Unlock()

	if w.stdout != nil {
		_, _ = w.stdout.Write(p)
	}

	if w.maxBytes > 0 && w.size+int64(len(p)) > w.maxBytes {
		_ = w.file.Close()
		_ = os.Rename(w.path, w.path+".1")
		if err := w.open(); err != nil {
			return len(p), nil // không chặn ứng dụng vì lỗi log
		}
	}
	n, err := w.file.Write(p)
	w.size += int64(n)
	return n, err
}

func (w *rotatingWriter) Close() error {
	w.mu.Lock()
	defer w.mu.Unlock()
	return w.file.Close()
}

// setupLogging cấu hình logger gốc: dòng thời gian + file:line.
func setupLogging(cfg *Config) (*rotatingWriter, error) {
	w, err := newRotatingWriter(filepath.Join(cfg.LogDir, "phone-site.log"), cfg.LogMaxBytes, os.Stderr)
	if err != nil {
		log.Printf("cảnh báo: không mở được file log (%v), chỉ ghi ra stderr", err)
		log.SetFlags(log.LstdFlags | log.Lmicroseconds)
		return nil, nil
	}
	log.SetOutput(w)
	log.SetFlags(log.LstdFlags | log.Lmicroseconds)
	log.SetPrefix("")
	return w, nil
}

func logf(format string, args ...any) {
	log.Output(2, fmt.Sprintf(format, args...))
}
