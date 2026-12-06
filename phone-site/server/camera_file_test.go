package main

import (
	"os"
	"path/filepath"
	"strings"
	"sync"
	"testing"
	"time"
)

// #17: writeCmd phải ghi nguyên tử (rename) để helper không thấy file dở, và
// nội dung đúng định dạng "action uid seq".
func TestWriteCmdAtomicFormat(t *testing.T) {
	app, _, _ := newAdminTestApp(t)
	cams, _ := app.admin.cam.List()
	cam := cams[0]

	seq, err := app.admin.cam.writeCmd(&cam, "start")
	if err != nil {
		t.Fatalf("writeCmd: %v", err)
	}
	if seq <= 0 {
		t.Fatalf("seq phải > 0, nhận %d", seq)
	}

	b, err := os.ReadFile(app.cfg.CamCmdFile)
	if err != nil {
		t.Fatal(err)
	}
	fields := strings.Fields(string(b))
	if len(fields) != 3 {
		t.Fatalf("cmd file phải có 3 trường, nhận %q", string(b))
	}
	if fields[0] != "start" || fields[1] != cam.UID {
		t.Errorf("nội dung sai: %q", string(b))
	}
	if fields[2] != itoaInt(seq) {
		t.Errorf("seq trong file %q != %d", fields[2], seq)
	}

	// Không còn file tạm nào bị bỏ lại (.camcmd-*).
	entries, _ := os.ReadDir(filepath.Dir(app.cfg.CamCmdFile))
	for _, e := range entries {
		if strings.HasPrefix(e.Name(), ".camcmd-") {
			t.Errorf("còn file tạm: %s", e.Name())
		}
	}
}

// Ghi đồng thời nhiều lệnh không được tạo file dở (mọi lần đọc đều parse được).
func TestWriteCmdConcurrentNoPartialReads(t *testing.T) {
	app, _, _ := newAdminTestApp(t)
	cams, _ := app.admin.cam.List()
	cam := cams[0]

	var wg sync.WaitGroup
	stop := make(chan struct{})
	bad := make(chan string, 1)

	// Reader: đọc liên tục, mọi nội dung phải có 3 trường.
	wg.Add(1)
	go func() {
		defer wg.Done()
		for {
			select {
			case <-stop:
				return
			default:
			}
			b, err := os.ReadFile(app.cfg.CamCmdFile)
			if err != nil {
				continue // chưa có file
			}
			if len(strings.Fields(string(b))) != 3 {
				select {
				case bad <- string(b):
				default:
				}
				return
			}
		}
	}()

	// Writer: 50 lần ghi.
	wg.Add(1)
	go func() {
		defer wg.Done()
		for i := 0; i < 50; i++ {
			_, _ = app.admin.cam.writeCmd(&cam, "start")
		}
	}()

	time.Sleep(150 * time.Millisecond)
	close(stop)
	wg.Wait()
	select {
	case b := <-bad:
		t.Fatalf("đọc phải file dở: %q", b)
	default:
	}
}

// Status file đọc được JSON sau khi helper ghi (mô phỏng format helper).
func TestReadHelperStatus(t *testing.T) {
	app, _, _ := newAdminTestApp(t)
	app.cfg.CamStatusFile = filepath.Join(t.TempDir(), "cam.status")

	if _, ok := app.admin.cam.readHelperStatus(); ok {
		t.Error("chưa có file thì không đọc được")
	}

	body := `{"uid":"abc","state":"ready","seq":3,"at":1796559000,"error":""}`
	if err := os.WriteFile(app.cfg.CamStatusFile, []byte(body), 0o644); err != nil {
		t.Fatal(err)
	}
	st, ok := app.admin.cam.readHelperStatus()
	if !ok {
		t.Fatal("phải đọc được status")
	}
	if st.State != "ready" || st.Seq != 3 || st.UID != "abc" {
		t.Errorf("parse sai: %+v", st)
	}

	// JSON hỏng → không panic, trả false.
	_ = os.WriteFile(app.cfg.CamStatusFile, []byte("{dở"), 0o644)
	if _, ok := app.admin.cam.readHelperStatus(); ok {
		t.Error("JSON hỏng phải trả false")
	}
}

func itoaInt(n int64) string {
	if n == 0 {
		return "0"
	}
	var b []byte
	for n > 0 {
		b = append([]byte{byte('0' + n%10)}, b...)
		n /= 10
	}
	return string(b)
}
