// KYN Health Passport for Windows: the same app as the phones, in its own window.
// Readings stay on this computer, encrypted, in the app's own storage.
const { app, BrowserWindow, shell } = require("electron");
const path = require("path");

if (!app.requestSingleInstanceLock()) app.quit();

function isExternal(url) { return /^(https?:|mailto:|tel:)/i.test(url); }

function createWindow() {
  const win = new BrowserWindow({
    width: 480, height: 900, minWidth: 360, minHeight: 600,
    title: "KYN Health Passport", backgroundColor: "#fbf6ee",
    icon: path.join(__dirname, "build", "icon.png"),
    autoHideMenuBar: true,
    webPreferences: { contextIsolation: true, nodeIntegration: false, sandbox: true, spellcheck: false }
  });
  win.loadFile(path.join(__dirname, "www", "index.html"), { query: { client: "1" } });
  win.webContents.setWindowOpenHandler(({ url }) => { if (isExternal(url)) shell.openExternal(url); return { action: "deny" }; });
  win.webContents.on("will-navigate", (e, url) => { if (isExternal(url)) { e.preventDefault(); shell.openExternal(url); } });
}

app.on("second-instance", () => { const w = BrowserWindow.getAllWindows()[0]; if (w) { if (w.isMinimized()) w.restore(); w.focus(); } });
app.whenReady().then(createWindow);
app.on("window-all-closed", () => app.quit());
