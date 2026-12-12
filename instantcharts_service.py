"""
Quotes HTTP service as a Windows service.

Implemented with the standard library only (ctypes), no third-party tools.
The service runs a child process:

    php.exe instantcharts_quotes.php duration=0

and supervises it: restarts on failure, terminates on service stop.

Commands (run as administrator, except console):

    python instantcharts_service.py install     install the service
    python instantcharts_service.py start       start
    python instantcharts_service.py stop        stop
    python instantcharts_service.py uninstall   remove the service
    python instantcharts_service.py status      state
    python instantcharts_service.py console     run in console (debug)
"""

import ctypes
import ctypes.wintypes as wt
import os
import subprocess
import sys
import threading
import time

SERVICE_NAME = "InstantChartsQuotes"
SERVICE_DISPLAY = "InstantCharts Quote Server"

PROJECT = os.path.dirname(os.path.abspath(__file__))
PHP = r"C:\server\php\php.exe"
ENTRY = os.path.join(PROJECT, "instantcharts_quotes.php")
LOG_DIR = os.path.join(PROJECT, "instantcharts_12c297ea")
LOG_FILE = os.path.join(LOG_DIR, "07btc_com_service.log")

SERVICE_WIN32_OWN_PROCESS = 0x00000010
SERVICE_STOPPED = 0x00000001
SERVICE_START_PENDING = 0x00000002
SERVICE_STOP_PENDING = 0x00000003
SERVICE_RUNNING = 0x00000004
SERVICE_ACCEPT_STOP = 0x00000001
SERVICE_ACCEPT_SHUTDOWN = 0x00000004
SERVICE_CONTROL_STOP = 0x00000001
SERVICE_CONTROL_SHUTDOWN = 0x00000005

advapi32 = ctypes.WinDLL("advapi32", use_last_error=True)


class SERVICE_STATUS(ctypes.Structure):
    _fields_ = [
        ("dwServiceType", wt.DWORD),
        ("dwCurrentState", wt.DWORD),
        ("dwControlsAccepted", wt.DWORD),
        ("dwWin32ExitCode", wt.DWORD),
        ("dwServiceSpecificExitCode", wt.DWORD),
        ("dwCheckPoint", wt.DWORD),
        ("dwWaitHint", wt.DWORD),
    ]


class SERVICE_TABLE_ENTRYW(ctypes.Structure):
    _fields_ = [
        ("lpServiceName", wt.LPWSTR),
        ("lpServiceProc", ctypes.c_void_p),
    ]


HANDLER_FN = ctypes.WINFUNCTYPE(None, wt.DWORD, wt.DWORD, ctypes.c_void_p, ctypes.c_void_p)
MAIN_FN = ctypes.WINFUNCTYPE(None, wt.DWORD, ctypes.POINTER(wt.LPWSTR))

advapi32.RegisterServiceCtrlHandlerExW.restype = wt.HANDLE
advapi32.RegisterServiceCtrlHandlerExW.argtypes = [wt.LPCWSTR, HANDLER_FN, ctypes.c_void_p]
advapi32.SetServiceStatus.restype = wt.BOOL
advapi32.SetServiceStatus.argtypes = [wt.HANDLE, ctypes.POINTER(SERVICE_STATUS)]
advapi32.StartServiceCtrlDispatcherW.restype = wt.BOOL
advapi32.StartServiceCtrlDispatcherW.argtypes = [ctypes.POINTER(SERVICE_TABLE_ENTRYW)]


def log(message: str) -> None:
    line = f"{time.strftime('%Y-%m-%d %H:%M:%S')} {message}"
    try:
        os.makedirs(LOG_DIR, exist_ok=True)
        with open(LOG_FILE, "a", encoding="utf-8") as fh:
            fh.write(line + "\n")
    except OSError:
        pass
    if sys.stdout is not None and sys.stdout.isatty():
        print(line, flush=True)


class QuotesService:
    """Service: keeps the child PHP process alive."""

    def __init__(self) -> None:
        self.status_handle = None
        self.status = SERVICE_STATUS()
        self.status.dwServiceType = SERVICE_WIN32_OWN_PROCESS
        self.status.dwCurrentState = SERVICE_STOPPED
        self.stop_event = threading.Event()
        self.child = None
        self._handler = HANDLER_FN(self._control)

    def _report(self, state: int, controls: int = 0, checkpoint: int = 0, wait_hint: int = 0) -> None:
        self.status.dwCurrentState = state
        self.status.dwControlsAccepted = controls
        self.status.dwCheckPoint = checkpoint
        self.status.dwWaitHint = wait_hint
        if self.status_handle:
            advapi32.SetServiceStatus(self.status_handle, ctypes.byref(self.status))

    def _control(self, control: int, event_type: int, event_data, context) -> None:
        if control in (SERVICE_CONTROL_STOP, SERVICE_CONTROL_SHUTDOWN):
            log(f"stop command received (control={control})")
            self._report(SERVICE_STOP_PENDING, 0, 1, 15000)
            self.stop_event.set()

    def _start_child(self) -> None:
        flags = 0x08000000
        self.child = subprocess.Popen(
            [PHP, ENTRY, "duration=0"],
            cwd=PROJECT,
            stdout=subprocess.DEVNULL,
            stderr=subprocess.DEVNULL,
            creationflags=flags,
        )
        log(f"PHP started, PID {self.child.pid}")

    def _stop_child(self) -> None:
        if self.child and self.child.poll() is None:
            log(f"stopping PHP PID {self.child.pid}")
            self.child.terminate()
            try:
                self.child.wait(timeout=15)
            except subprocess.TimeoutExpired:
                self.child.kill()
                self.child.wait(timeout=5)
            log("PHP stopped")

    def _loop(self) -> None:
        restarts = 0
        while not self.stop_event.is_set():
            if self.child is None or self.child.poll() is not None:
                if self.child is not None:
                    log(f"PHP exited with code {self.child.returncode}")
                    restarts += 1
                if restarts > 0 and not self.stop_event.is_set():
                    time.sleep(min(30, restarts * 2))
                if not self.stop_event.is_set():
                    try:
                        self._start_child()
                    except OSError as exc:
                        log(f"failed to start PHP: {exc}")
            self.stop_event.wait(2)
        self._stop_child()

    def run(self) -> None:
        self.status_handle = advapi32.RegisterServiceCtrlHandlerExW(SERVICE_NAME, self._handler, None)
        if not self.status_handle:
            log(f"RegisterServiceCtrlHandlerExW failed: {ctypes.get_last_error()}")
            return
        self._report(SERVICE_START_PENDING, 0, 1, 3000)
        try:
            self._report(SERVICE_RUNNING, SERVICE_ACCEPT_STOP | SERVICE_ACCEPT_SHUTDOWN)
            log("service started")
            self._loop()
        finally:
            log("service stopped")
            self._report(SERVICE_STOPPED)


def _service_main(argc, argv) -> None:
    QuotesService().run()


def run_console() -> None:
    """Run without SCM, for testing and debugging."""
    log("console start")
    service = QuotesService()
    t = threading.Thread(target=service._loop, daemon=True)
    try:
        service._start_child()
    except OSError as exc:
        log(f"failed to start PHP: {exc}")
        return
    t.start()
    try:
        while t.is_alive():
            time.sleep(1)
    except KeyboardInterrupt:
        log("interrupted by user")
        service.stop_event.set()
        t.join(timeout=20)


def run_service_dispatcher() -> None:
    entry = SERVICE_TABLE_ENTRYW(SERVICE_NAME, ctypes.cast(MAIN_FN(_service_main), ctypes.c_void_p))
    table = (SERVICE_TABLE_ENTRYW * 2)()
    table[0] = entry
    table[1] = SERVICE_TABLE_ENTRYW(None, None)
    if not advapi32.StartServiceCtrlDispatcherW(table):
        code = ctypes.get_last_error()
        if code == 1063:
            print("This file is started by the Windows service. For debugging: python instantcharts_service.py console")
            sys.exit(1)
        print(f"StartServiceCtrlDispatcherW failed: {code}")
        sys.exit(1)


def sc(*args: str) -> int:
    return subprocess.run(["sc.exe", *args], capture_output=True, text=True).returncode


def main() -> None:
    cmd = sys.argv[1] if len(sys.argv) > 1 else "console"
    if cmd == "console":
        run_console()
    elif cmd == "install":
        sc("delete", SERVICE_NAME)
        time.sleep(1)
        sc("create", SERVICE_NAME, "binPath=", f'"{sys.executable}" "{os.path.abspath(__file__)}" run',
           "start=", "auto", "DisplayName=", SERVICE_DISPLAY)
        sc("description", SERVICE_NAME, "Binance futures quotes: MySQL + DBC 2189")
        sc("failure", SERVICE_NAME, "reset=", "86400", "actions=", "restart/5000/restart/10000/restart/30000")
        print(f"Service {SERVICE_NAME} installed")
    elif cmd == "uninstall":
        sc("stop", SERVICE_NAME)
        time.sleep(3)
        sc("delete", SERVICE_NAME)
        print(f"Service {SERVICE_NAME} removed")
    elif cmd == "start":
        print("start:", sc("start", SERVICE_NAME))
    elif cmd == "stop":
        print("stop:", sc("stop", SERVICE_NAME))
    elif cmd == "status":
        subprocess.run(["sc.exe", "query", SERVICE_NAME])
    elif cmd in ("run", "service"):
        run_service_dispatcher()
    else:
        print(__doc__)


if __name__ == "__main__":
    main()
