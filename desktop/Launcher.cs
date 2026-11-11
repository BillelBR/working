// Attendance platform: desktop launcher for Windows.
// One small program that starts what the platform needs (MySQL if it is not running, the web server, the background worker), keeps it
// running, shows its state in a window and in the tray, and opens the platform in its own window like an ordinary application.
// The server still listens on the network: phones and other computers keep using the platform exactly as before.
// Built with the C# compiler that comes with Windows (desktop\build.bat), no installation of anything else.
using System;
using System.Collections.Generic;
using System.Diagnostics;
using System.Drawing;
using System.Drawing.Drawing2D;
using System.Globalization;
using System.IO;
using System.Net.NetworkInformation;
using System.Net.Sockets;
using System.Runtime.InteropServices;
using System.Text;
using System.Text.RegularExpressions;
using System.Threading;
using System.Windows.Forms;
using Microsoft.Win32;

namespace AttendanceLauncher
{
    internal static class Program
    {
        [STAThread]
        private static void Main(string[] args)
        {
            Application.EnableVisualStyles();
            Application.SetCompatibleTextRenderingDefault(false);
            string root = Launcher.FindRoot();
            bool stop = Array.IndexOf(args, "--stop") >= 0;
            bool created;
            Mutex mutex = new Mutex(true, @"Local\AttendancePlatformLauncher", out created);
            EventWaitHandle show = new EventWaitHandle(false, EventResetMode.AutoReset, @"Local\AttendancePlatformLauncherShow");
            EventWaitHandle quit = new EventWaitHandle(false, EventResetMode.AutoReset, @"Local\AttendancePlatformLauncherQuit");
            if (!created)                                   // already running: ask it to show itself (or to stop) and leave
            {
                if (stop) { quit.Set(); } else { show.Set(); }
                return;
            }
            if (stop) { return; }
            if (root == null)
            {
                MessageBox.Show("The platform folder was not found.\nPut Attendance.exe in the folder that contains public\\index.php.", "Attendance", MessageBoxButtons.OK, MessageBoxIcon.Error);
                return;
            }
            Launcher app = new Launcher(root, show, quit, Array.IndexOf(args, "--minimized") >= 0, Array.IndexOf(args, "--no-browser") >= 0);
            Application.Run(app);
            GC.KeepAlive(mutex);
        }
    }

    internal sealed class Launcher : Form
    {
        // ---------------- settings (launcher.ini next to the program) ----------------
        private readonly string root;
        private string php, mysqld, mysqlIni, mysqladmin;
        private int port = 8080;
        private bool autostartMysql = true;
        private readonly Dictionary<string, string> ini = new Dictionary<string, string>();

        // ---------------- state ----------------
        private Process web, worker, db;
        private bool weStartedMysql;
        private IntPtr job = IntPtr.Zero;
        private readonly EventWaitHandle showEvent, quitEvent;
        private readonly bool startMinimized, noBrowser;
        private bool quitting;
        private int restarts;
        private DateTime restartWindow = DateTime.Now;
        private string lan = "";
        private string lang = "en";
        private Dictionary<string, string> T;
        private readonly string logFile;
        private readonly string profileDir;

        // ---------------- controls ----------------
        private NotifyIcon tray;
        private Label statusLabel, localLabel, lanLabel, fwLabel, hintLabel;
        private TextBox localBox, lanBox;
        private Button openBtn, gateBtn, copyBtn, restartBtn, logBtn, quitBtn;
        private CheckBox autoBox;
        private LinkLabel fwLink;
        private Panel dot;
        private System.Windows.Forms.Timer timer;
        private Icon appIcon;
        private ContextMenuStrip menu;

        public Launcher(string root, EventWaitHandle show, EventWaitHandle quit, bool minimized, bool noBrowser)
        {
            this.root = root;
            this.showEvent = show;
            this.quitEvent = quit;
            this.startMinimized = minimized;
            this.noBrowser = noBrowser;
            this.logFile = Path.Combine(root, @"storage\logs\launcher.log");
            this.profileDir = Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData), @"AttendancePlatform\browser");
            LoadIni();
            PickLanguage();
            BuildUi();
            Thread t = new Thread(WaitSignals);
            t.IsBackground = true;
            t.Start();
        }

        // ================================ start-up ================================

        public static string FindRoot()
        {
            string dir = AppDomain.CurrentDomain.BaseDirectory;
            for (int i = 0; i < 3 && dir != null; i++)
            {
                if (File.Exists(Path.Combine(dir, @"public\index.php"))) { return dir.TrimEnd('\\'); }
                DirectoryInfo p = Directory.GetParent(dir.TrimEnd('\\'));
                dir = p == null ? null : p.FullName;
            }
            return null;
        }

        private void LoadIni()
        {
            string f = Path.Combine(root, "launcher.ini");
            if (File.Exists(f))
            {
                foreach (string raw in File.ReadAllLines(f, Encoding.UTF8))
                {
                    string line = raw.Trim();
                    if (line.Length == 0 || line.StartsWith("#") || line.StartsWith(";")) { continue; }
                    int eq = line.IndexOf('=');
                    if (eq > 0) { ini[line.Substring(0, eq).Trim().ToLowerInvariant()] = line.Substring(eq + 1).Trim(); }
                }
            }
            int p;
            if (ini.ContainsKey("port") && int.TryParse(ini["port"], out p) && p > 1023 && p < 65536) { port = p; }
            autostartMysql = !ini.ContainsKey("mysql_autostart") || ini["mysql_autostart"] != "0";
            string xampp = FirstExisting(new string[] { Get("xampp", ""), @"C:\xampp", @"D:\xampp", @"E:\xampp", @"C:\Program Files\xampp" }, @"php\php.exe");
            php = Get("php", xampp == null ? "" : Path.Combine(xampp, @"php\php.exe"));
            mysqld = Get("mysqld", xampp == null ? "" : Path.Combine(xampp, @"mysql\bin\mysqld.exe"));
            mysqlIni = Get("mysql_ini", xampp == null ? "" : Path.Combine(xampp, @"mysql\bin\my.ini"));
            mysqladmin = Get("mysqladmin", xampp == null ? "" : Path.Combine(xampp, @"mysql\bin\mysqladmin.exe"));
        }

        private string Get(string key, string def) { string v; return ini.TryGetValue(key, out v) && v.Length > 0 ? v : def; }

        private static string FirstExisting(string[] roots, string rel)
        {
            foreach (string r in roots) { if (!string.IsNullOrEmpty(r) && File.Exists(Path.Combine(r, rel))) { return r; } }
            return null;
        }

        private void PickLanguage()
        {
            string l = Get("language", CultureInfo.CurrentUICulture.TwoLetterISOLanguageName).ToLowerInvariant();
            lang = (l == "ar" || l == "fr") ? l : "en";
            T = Texts.For(lang);
        }

        // ================================ interface ================================

        private void BuildUi()
        {
            appIcon = MakeIcon();
            Icon = appIcon;
            Text = T["title"];
            FormBorderStyle = FormBorderStyle.FixedDialog;
            MaximizeBox = false;
            StartPosition = FormStartPosition.CenterScreen;
            ClientSize = new Size(560, 486);
            Font = new Font("Segoe UI", 10f);
            BackColor = Color.FromArgb(244, 245, 252);
            if (lang == "ar") { RightToLeft = RightToLeft.Yes; RightToLeftLayout = true; }

            Panel head = new Panel();
            head.Dock = DockStyle.Top;
            head.Height = 84;
            head.Paint += delegate (object s, PaintEventArgs e)
            {
                using (LinearGradientBrush b = new LinearGradientBrush(head.ClientRectangle, Color.FromArgb(122, 99, 255), Color.FromArgb(74, 51, 220), 20f))
                {
                    e.Graphics.FillRectangle(b, head.ClientRectangle);
                }
                e.Graphics.SmoothingMode = SmoothingMode.AntiAlias;
                int x = lang == "ar" ? head.Width - 70 : 22;
                e.Graphics.DrawIcon(appIcon, new Rectangle(x, 20, 44, 44));
                using (Font f = new Font("Segoe UI Semibold", 15f))
                using (Font f2 = new Font("Segoe UI", 9.5f))
                using (StringFormat sf = new StringFormat())
                {
                    if (lang == "ar") { sf.Alignment = StringAlignment.Far; sf.FormatFlags = StringFormatFlags.DirectionRightToLeft; }
                    Rectangle r1 = lang == "ar" ? new Rectangle(20, 16, head.Width - 100, 32) : new Rectangle(78, 16, head.Width - 100, 32);
                    Rectangle r2 = lang == "ar" ? new Rectangle(20, 48, head.Width - 100, 24) : new Rectangle(78, 48, head.Width - 100, 24);
                    e.Graphics.DrawString(T["title"], f, Brushes.White, r1, sf);
                    e.Graphics.DrawString(T["subtitle"], f2, new SolidBrush(Color.FromArgb(225, 220, 255)), r2, sf);
                }
            };
            Controls.Add(head);

            dot = new Panel(); dot.Size = new Size(14, 14);
            dot.Paint += delegate (object s, PaintEventArgs e) { e.Graphics.SmoothingMode = SmoothingMode.AntiAlias; using (SolidBrush b = new SolidBrush(dot.BackColor)) { e.Graphics.Clear(BackColor); e.Graphics.FillEllipse(b, 0, 0, 13, 13); } };
            statusLabel = new Label(); statusLabel.AutoSize = false; statusLabel.Font = new Font("Segoe UI Semibold", 11f);
            localLabel = new Label(); localLabel.Text = T["local"]; localLabel.AutoSize = false;
            localBox = new TextBox(); localBox.ReadOnly = true; localBox.BackColor = Color.White; localBox.RightToLeft = RightToLeft.No; localBox.TextAlign = HorizontalAlignment.Left;
            lanLabel = new Label(); lanLabel.Text = T["lan"]; lanLabel.AutoSize = false;
            lanBox = new TextBox(); lanBox.ReadOnly = true; lanBox.BackColor = Color.White; lanBox.RightToLeft = RightToLeft.No; lanBox.TextAlign = HorizontalAlignment.Left;
            hintLabel = new Label(); hintLabel.Text = T["hint"]; hintLabel.ForeColor = Color.FromArgb(105, 108, 140); hintLabel.AutoSize = false; hintLabel.Font = new Font("Segoe UI", 9f);
            copyBtn = MakeButton(T["copy"], false); copyBtn.Click += delegate { CopyLan(); };
            openBtn = MakeButton(T["open"], true); openBtn.Click += delegate { OpenApp("/"); };
            gateBtn = MakeButton(T["gate"], false); gateBtn.Click += delegate { OpenApp("/gate"); };
            fwLabel = new Label(); fwLabel.AutoSize = false; fwLabel.Font = new Font("Segoe UI", 9f);
            fwLink = new LinkLabel(); fwLink.Text = T["fw_allow"]; fwLink.AutoSize = false; fwLink.Font = new Font("Segoe UI", 9f); fwLink.LinkClicked += delegate { AllowFirewall(); };
            autoBox = new CheckBox(); autoBox.Text = T["autostart"]; autoBox.AutoSize = false; autoBox.Checked = IsAutostart(); autoBox.CheckedChanged += delegate { SetAutostart(autoBox.Checked); };
            restartBtn = MakeButton(T["restart"], false); restartBtn.Click += delegate { RestartServer(); };
            logBtn = MakeButton(T["log"], false); logBtn.Click += delegate { OpenLog(); };
            quitBtn = MakeButton(T["quit"], false); quitBtn.Click += delegate { Quit(true); };

            int L = 24, W = 512, y = 104;
            Place(dot, L, y + 5, 14, 14, W);
            Place(statusLabel, L + 22, y, W - 22, 26, W);
            y += 38; Place(localLabel, L, y, W, 20, W);
            y += 22; Place(localBox, L, y, 410, 26, W); Place(openBtnSmall(), L + 420, y - 1, 92, 28, W);
            y += 38; Place(lanLabel, L, y, W, 20, W);
            y += 22; Place(lanBox, L, y, 410, 26, W); Place(copyBtn, L + 420, y - 1, 92, 28, W);
            y += 32; Place(hintLabel, L, y, W, 36, W);
            y += 44; Place(openBtn, L, y, 250, 42, W); Place(gateBtn, L + 262, y, 250, 42, W);
            y += 56; Place(fwLabel, L, y, W, 20, W);
            y += 20; Place(fwLink, L, y, W, 20, W);
            y += 28; Place(autoBox, L, y, W, 24, W);
            y += 36; Place(restartBtn, L, y, 120, 32, W); Place(logBtn, L + 130, y, 120, 32, W); Place(quitBtn, L + W - 120, y, 120, 32, W);

            menu = new ContextMenuStrip();
            menu.Items.Add(T["open"], null, delegate { OpenApp("/"); }).Font = new Font("Segoe UI Semibold", 9.5f);
            menu.Items.Add(T["gate"], null, delegate { OpenApp("/gate"); });
            menu.Items.Add(T["window"], null, delegate { ShowWindow(); });
            menu.Items.Add(new ToolStripSeparator());
            menu.Items.Add(T["quit"], null, delegate { Quit(true); });
            tray = new NotifyIcon();
            tray.Icon = appIcon;
            tray.Text = T["title"];
            tray.ContextMenuStrip = menu;
            tray.Visible = true;
            tray.DoubleClick += delegate { OpenApp("/"); };

            timer = new System.Windows.Forms.Timer();
            timer.Interval = 4000;
            timer.Tick += delegate { Watch(); };
        }

        private Button openBtnSmall() { Button b = MakeButton(T["open_short"], false); b.Click += delegate { OpenApp("/"); }; return b; }

        private void Place(Control c, int x, int y, int w, int h, int total)
        {
            // right to left: the form mirrors the whole layout by itself (RightToLeftLayout)
            c.SetBounds(x, y, w, h);
            if (c is Label || c is LinkLabel || c is CheckBox) { c.RightToLeft = lang == "ar" ? RightToLeft.Yes : RightToLeft.No; }
            Controls.Add(c);
        }

        private static Button MakeButton(string text, bool primary)
        {
            Button b = new Button();
            b.Text = text; b.FlatStyle = FlatStyle.Flat; b.Cursor = Cursors.Hand; b.UseVisualStyleBackColor = false;
            b.FlatAppearance.BorderSize = primary ? 0 : 1;
            b.FlatAppearance.BorderColor = Color.FromArgb(214, 216, 235);
            b.BackColor = primary ? Color.FromArgb(91, 69, 240) : Color.White;
            b.ForeColor = primary ? Color.White : Color.FromArgb(28, 27, 58);
            b.Font = new Font("Segoe UI Semibold", primary ? 11f : 9.5f);
            return b;
        }

        private static Icon MakeIcon()
        {
            using (Bitmap bmp = new Bitmap(64, 64))
            using (Graphics g = Graphics.FromImage(bmp))
            {
                g.SmoothingMode = SmoothingMode.AntiAlias;
                using (GraphicsPath p = Round(new RectangleF(2, 2, 60, 60), 15))
                using (LinearGradientBrush b = new LinearGradientBrush(new Rectangle(0, 0, 64, 64), Color.FromArgb(122, 99, 255), Color.FromArgb(74, 51, 220), 45f))
                {
                    g.FillPath(b, p);
                }
                using (Pen pen = new Pen(Color.White, 5f))
                {
                    pen.StartCap = LineCap.Round; pen.EndCap = LineCap.Round;
                    g.DrawEllipse(pen, 16, 16, 32, 32);
                    g.DrawLine(pen, 32, 24, 32, 33);
                    g.DrawLine(pen, 32, 33, 39, 37);
                }
                return Icon.FromHandle(bmp.GetHicon());
            }
        }

        private static GraphicsPath Round(RectangleF r, float rad)
        {
            GraphicsPath p = new GraphicsPath();
            p.AddArc(r.X, r.Y, rad * 2, rad * 2, 180, 90);
            p.AddArc(r.Right - rad * 2, r.Y, rad * 2, rad * 2, 270, 90);
            p.AddArc(r.Right - rad * 2, r.Bottom - rad * 2, rad * 2, rad * 2, 0, 90);
            p.AddArc(r.X, r.Bottom - rad * 2, rad * 2, rad * 2, 90, 90);
            p.CloseFigure();
            return p;
        }

        // ================================ life cycle ================================

        protected override void OnLoad(EventArgs e)
        {
            base.OnLoad(e);
            if (startMinimized) { Opacity = 0; ShowInTaskbar = false; BeginInvoke(new MethodInvoker(delegate { Hide(); Opacity = 1; ShowInTaskbar = true; })); }
            SetStatus("starting", Color.FromArgb(240, 180, 0));
            ThreadPool.QueueUserWorkItem(delegate { StartAll(); });
        }

        protected override void OnFormClosing(FormClosingEventArgs e)
        {
            if (!quitting && e.CloseReason == CloseReason.UserClosing)
            {
                e.Cancel = true;                           // the X only hides the window: the platform keeps running for everybody
                Hide();
                tray.ShowBalloonTip(2500, T["title"], T["hidden"], ToolTipIcon.Info);
                return;
            }
            base.OnFormClosing(e);
        }

        private void StartAll()
        {
            try
            {
                if (!File.Exists(php)) { Fail(T["err_php"]); return; }
                lan = LanAddress();
                Directory.CreateDirectory(Path.GetDirectoryName(logFile));
                job = CreateKillJob();
                if (autostartMysql && !PortOpen(3306) && File.Exists(mysqld))
                {
                    Log("starting MySQL");
                    string args = (File.Exists(mysqlIni) ? "--defaults-file=\"" + mysqlIni + "\" " : "") + "--standalone";
                    db = Spawn(mysqld, args, Path.GetDirectoryName(mysqld), false);
                    weStartedMysql = true;
                    for (int i = 0; i < 60 && !PortOpen(3306); i++) { Thread.Sleep(500); }
                    if (!PortOpen(3306)) { Log("MySQL did not answer on 3306"); }
                }
                if (PortOpen(port) && !IsOurServer()) { Fail(string.Format(T["err_port"], port)); return; }
                if (!PortOpen(port)) { StartWeb(); }
                else { Log("a platform server already answers on port " + port + ": reused"); }
                for (int i = 0; i < 40 && !PortOpen(port); i++) { Thread.Sleep(250); }
                if (!PortOpen(port)) { Fail(T["err_start"]); return; }
                StartWorker();
                BeginInvoke(new MethodInvoker(delegate
                {
                    Ready();
                    timer.Start();
                    if (!noBrowser && !startMinimized) { OpenApp("/"); }
                }));
            }
            catch (Exception ex) { Log("start failed: " + ex); Fail(ex.Message); }
        }

        private void StartWeb()
        {
            // php's built-in server on every network card, with the address phones must use in its environment (the platform writes it in the messages)
            string args = "-S 0.0.0.0:" + port + " -t public public\\index.php";
            web = Spawn(php, args, root, true);
            Log("web server started: " + args);
        }

        private void StartWorker()
        {
            if (worker != null && !worker.HasExited) { return; }
            if (File.Exists(Path.Combine(root, @"bin\worker.php"))) { worker = Spawn(php, "bin\\worker.php", root, true); Log("worker started"); }
        }

        private Process Spawn(string exe, string args, string dir, bool inJob)
        {
            ProcessStartInfo psi = new ProcessStartInfo(exe, args);
            psi.WorkingDirectory = dir;
            psi.UseShellExecute = false;
            psi.CreateNoWindow = true;
            psi.WindowStyle = ProcessWindowStyle.Hidden;
            psi.RedirectStandardError = true;
            psi.RedirectStandardOutput = true;
            if (lan.Length > 0) { psi.EnvironmentVariables["ATTENDANCE_PUBLIC_URL"] = "http://" + lan + ":" + port; }
            Process p = Process.Start(psi);
            p.ErrorDataReceived += delegate (object s, DataReceivedEventArgs e) { if (e.Data != null && Interesting(e.Data)) { Log(e.Data); } };
            p.OutputDataReceived += delegate { };
            p.BeginErrorReadLine();
            p.BeginOutputReadLine();
            if (inJob && job != IntPtr.Zero) { AssignProcessToJobObject(job, p.Handle); }
            return p;
        }

        private static bool Interesting(string line)
        {
            // the built-in server writes one line per request: only errors are kept
            return line.IndexOf("PHP ", StringComparison.Ordinal) >= 0 || line.IndexOf("Fatal", StringComparison.Ordinal) >= 0 || line.IndexOf("Warning", StringComparison.Ordinal) >= 0
                || Regex.IsMatch(line, @"\[(4|5)\d\d\]");
        }

        private void Watch()
        {
            if (quitting) { return; }
            bool alive = web == null ? PortOpen(port) : !web.HasExited;
            if (!alive)
            {
                if ((DateTime.Now - restartWindow).TotalMinutes > 1) { restartWindow = DateTime.Now; restarts = 0; }
                if (restarts < 5)
                {
                    restarts++;
                    SetStatus("starting", Color.FromArgb(240, 180, 0));
                    tray.ShowBalloonTip(2000, T["title"], T["restarting"], ToolTipIcon.Warning);
                    ThreadPool.QueueUserWorkItem(delegate { try { StartWeb(); Thread.Sleep(1500); } catch (Exception ex) { Log(ex.ToString()); } });
                }
                else { SetStatus("err_start", Color.FromArgb(214, 40, 70)); }
                return;
            }
            if (worker != null && worker.HasExited) { StartWorker(); }
            Ready();
        }

        private void RestartServer()
        {
            SetStatus("starting", Color.FromArgb(240, 180, 0));
            ThreadPool.QueueUserWorkItem(delegate
            {
                try
                {
                    KillQuietly(web); KillQuietly(worker);
                    Thread.Sleep(800);
                    StartWeb(); StartWorker();
                    for (int i = 0; i < 40 && !PortOpen(port); i++) { Thread.Sleep(250); }
                    BeginInvoke(new MethodInvoker(Ready));
                }
                catch (Exception ex) { Log(ex.ToString()); }
            });
        }

        private void Ready()
        {
            lan = LanAddress();
            SetStatus("running", Color.FromArgb(24, 160, 90));
            localBox.Text = "http://localhost:" + port;
            lanBox.Text = lan.Length > 0 ? "http://" + lan + ":" + port : T["no_network"];
            copyBtn.Enabled = lan.Length > 0;
            bool fw = FirewallRuleExists();
            fwLabel.Text = fw ? T["fw_ok"] : T["fw_no"];
            fwLabel.ForeColor = fw ? Color.FromArgb(24, 130, 80) : Color.FromArgb(180, 100, 0);
            fwLink.Visible = !fw;
            openBtn.Enabled = true; gateBtn.Enabled = true;
            tray.Text = T["title"] + " - " + localBox.Text;
        }

        private void SetStatus(string key, Color c)
        {
            if (InvokeRequired) { BeginInvoke(new MethodInvoker(delegate { SetStatus(key, c); })); return; }
            statusLabel.Text = T[key];
            dot.BackColor = c; dot.Invalidate();
            bool on = key == "running";
            openBtn.Enabled = on; gateBtn.Enabled = on;
        }

        private void Fail(string message)
        {
            Log("ERROR: " + message);
            BeginInvoke(new MethodInvoker(delegate
            {
                SetStatus("err", Color.FromArgb(214, 40, 70));
                Show(); WindowState = FormWindowState.Normal; Activate();
                MessageBox.Show(this, message, T["title"], MessageBoxButtons.OK, MessageBoxIcon.Error, MessageBoxDefaultButton.Button1, lang == "ar" ? MessageBoxOptions.RtlReading | MessageBoxOptions.RightAlign : 0);
            }));
        }

        private void Quit(bool ask)
        {
            if (ask)
            {
                DialogResult r = MessageBox.Show(this, T["quit_confirm"], T["title"], MessageBoxButtons.YesNo, MessageBoxIcon.Question, MessageBoxDefaultButton.Button2, lang == "ar" ? MessageBoxOptions.RtlReading | MessageBoxOptions.RightAlign : 0);
                if (r != DialogResult.Yes) { return; }
            }
            quitting = true;
            timer.Stop();
            tray.Visible = false;
            KillQuietly(web); KillQuietly(worker);
            if (weStartedMysql && File.Exists(mysqladmin))
            {
                try { ProcessStartInfo psi = new ProcessStartInfo(mysqladmin, "-uroot shutdown"); psi.CreateNoWindow = true; psi.UseShellExecute = false; Process p = Process.Start(psi); p.WaitForExit(15000); } catch (Exception ex) { Log(ex.ToString()); }
            }
            Application.Exit();
        }

        private void WaitSignals()
        {
            WaitHandle[] h = new WaitHandle[] { showEvent, quitEvent };
            while (true)
            {
                int i = WaitHandle.WaitAny(h);
                if (i == 0) { BeginInvoke(new MethodInvoker(delegate { OpenApp("/"); ShowWindow(); })); }
                else { BeginInvoke(new MethodInvoker(delegate { Quit(false); })); return; }
            }
        }

        private void ShowWindow() { Show(); WindowState = FormWindowState.Normal; Activate(); }

        // ================================ helpers ================================

        private void OpenApp(string path)
        {
            string url = "http://localhost:" + port + path;
            string browser = FindBrowser();
            try
            {
                if (browser != null)
                {
                    // its own window without tabs or address bar, in its own profile: it behaves like an application and does not touch the user's browsing
                    Directory.CreateDirectory(profileDir);
                    Process.Start(browser, "--app=" + url + " --user-data-dir=\"" + profileDir + "\" --no-first-run --no-default-browser-check --window-size=1366,860");
                }
                else { Process.Start(url); }
            }
            catch (Exception ex) { Log("open: " + ex.Message); try { Process.Start(url); } catch (Exception) { } }
        }

        private static string FindBrowser()
        {
            string pf = Environment.GetEnvironmentVariable("ProgramFiles");
            string pf86 = Environment.GetEnvironmentVariable("ProgramFiles(x86)");
            string local = Environment.GetEnvironmentVariable("LocalAppData");
            string[] c = {
                pf86 + @"\Microsoft\Edge\Application\msedge.exe", pf + @"\Microsoft\Edge\Application\msedge.exe",
                pf + @"\Google\Chrome\Application\chrome.exe", pf86 + @"\Google\Chrome\Application\chrome.exe", local + @"\Google\Chrome\Application\chrome.exe"
            };
            foreach (string p in c) { if (!string.IsNullOrEmpty(p) && File.Exists(p)) { return p; } }
            return null;
        }

        private void CopyLan() { if (lan.Length > 0) { Clipboard.SetText("http://" + lan + ":" + port); copyBtn.Text = T["copied"]; ThreadPool.QueueUserWorkItem(delegate { Thread.Sleep(1500); try { BeginInvoke(new MethodInvoker(delegate { copyBtn.Text = T["copy"]; })); } catch (Exception) { } }); } }

        private void OpenLog() { try { if (!File.Exists(logFile)) { File.WriteAllText(logFile, ""); } Process.Start("notepad.exe", "\"" + logFile + "\""); } catch (Exception) { } }

        private void Log(string line)
        {
            try { lock (logFile) { if (File.Exists(logFile) && new FileInfo(logFile).Length > 400000) { File.WriteAllText(logFile, ""); } File.AppendAllText(logFile, DateTime.Now.ToString("yyyy-MM-dd HH:mm:ss") + "  " + line + Environment.NewLine); } } catch (Exception) { }
        }

        private static bool PortOpen(int p)
        {
            try
            {
                using (TcpClient c = new TcpClient())
                {
                    IAsyncResult r = c.BeginConnect("127.0.0.1", p, null, null);
                    bool ok = r.AsyncWaitHandle.WaitOne(400) && c.Connected;
                    return ok;
                }
            }
            catch (Exception) { return false; }
        }

        /// <summary>True when what answers on our port is the platform itself (its sign-in page), not another program.</summary>
        private bool IsOurServer()
        {
            try
            {
                System.Net.HttpWebRequest rq = (System.Net.HttpWebRequest)System.Net.WebRequest.Create("http://127.0.0.1:" + port + "/login");
                rq.Timeout = 2500;
                using (System.Net.HttpWebResponse rs = (System.Net.HttpWebResponse)rq.GetResponse())
                using (StreamReader sr = new StreamReader(rs.GetResponseStream())) { return sr.ReadToEnd().IndexOf("wk_", StringComparison.Ordinal) >= 0 || rs.Headers["Content-Security-Policy"] != null; }
            }
            catch (Exception) { return false; }
        }

        private static string LanAddress()
        {
            string best = "";
            foreach (NetworkInterface n in NetworkInterface.GetAllNetworkInterfaces())
            {
                if (n.OperationalStatus != OperationalStatus.Up || n.NetworkInterfaceType == NetworkInterfaceType.Loopback || n.NetworkInterfaceType == NetworkInterfaceType.Tunnel) { continue; }
                string desc = n.Description.ToLowerInvariant();
                if (desc.Contains("virtual") || desc.Contains("vmware") || desc.Contains("hyper-v") || desc.Contains("vethernet") || desc.Contains("wsl")) { continue; }
                foreach (UnicastIPAddressInformation u in n.GetIPProperties().UnicastAddresses)
                {
                    if (u.Address.AddressFamily != AddressFamily.InterNetwork) { continue; }
                    byte[] b = u.Address.GetAddressBytes();
                    bool priv = b[0] == 10 || (b[0] == 192 && b[1] == 168) || (b[0] == 172 && b[1] >= 16 && b[1] <= 31);
                    if (priv && (best.Length == 0 || b[0] == 192)) { best = u.Address.ToString(); }
                }
            }
            return best;
        }

        private static void KillQuietly(Process p) { try { if (p != null && !p.HasExited) { p.Kill(); } } catch (Exception) { } }

        // ---------------- firewall ----------------
        private const string FwName = "Attendance platform";

        private bool FirewallRuleExists()
        {
            try
            {
                ProcessStartInfo psi = new ProcessStartInfo("netsh", "advfirewall firewall show rule name=\"" + FwName + "\"");
                psi.CreateNoWindow = true; psi.UseShellExecute = false; psi.RedirectStandardOutput = true;
                Process p = Process.Start(psi);
                string o = p.StandardOutput.ReadToEnd();
                p.WaitForExit(5000);
                return p.ExitCode == 0 && o.IndexOf(port.ToString(), StringComparison.Ordinal) >= 0;
            }
            catch (Exception) { return false; }
        }

        private void AllowFirewall()
        {
            try
            {
                // one rule for the port, only on private and domain networks (never on public Wi-Fi); Windows asks the administrator to confirm
                ProcessStartInfo psi = new ProcessStartInfo("netsh", "advfirewall firewall add rule name=\"" + FwName + "\" dir=in action=allow protocol=TCP localport=" + port + " profile=private,domain");
                psi.Verb = "runas"; psi.UseShellExecute = true; psi.WindowStyle = ProcessWindowStyle.Hidden;
                Process p = Process.Start(psi);
                p.WaitForExit(30000);
                Ready();
            }
            catch (Exception ex) { Log("firewall: " + ex.Message); }
        }

        // ---------------- start with Windows ----------------
        private const string RunKey = @"Software\Microsoft\Windows\CurrentVersion\Run";

        private static bool IsAutostart()
        {
            using (RegistryKey k = Registry.CurrentUser.OpenSubKey(RunKey)) { return k != null && k.GetValue("AttendancePlatform") != null; }
        }

        private static void SetAutostart(bool on)
        {
            using (RegistryKey k = Registry.CurrentUser.OpenSubKey(RunKey, true))
            {
                if (k == null) { return; }
                if (on) { k.SetValue("AttendancePlatform", "\"" + Application.ExecutablePath + "\" --minimized"); } else { k.DeleteValue("AttendancePlatform", false); }
            }
        }

        // ---------------- a job that dies with us: the server cannot be left running by mistake ----------------
        [DllImport("kernel32.dll", CharSet = CharSet.Unicode)] private static extern IntPtr CreateJobObject(IntPtr attrs, string name);
        [DllImport("kernel32.dll")] private static extern bool SetInformationJobObject(IntPtr job, int infoType, IntPtr info, uint size);
        [DllImport("kernel32.dll")] private static extern bool AssignProcessToJobObject(IntPtr job, IntPtr process);

        [StructLayout(LayoutKind.Sequential)]
        private struct BasicLimit { public long PerProcessUserTimeLimit; public long PerJobUserTimeLimit; public uint LimitFlags; public UIntPtr MinimumWorkingSetSize; public UIntPtr MaximumWorkingSetSize; public uint ActiveProcessLimit; public UIntPtr Affinity; public uint PriorityClass; public uint SchedulingClass; }
        [StructLayout(LayoutKind.Sequential)]
        private struct IoCounters { public ulong a, b, c, d, e, f; }
        [StructLayout(LayoutKind.Sequential)]
        private struct ExtendedLimit { public BasicLimit Basic; public IoCounters Io; public UIntPtr ProcessMemoryLimit; public UIntPtr JobMemoryLimit; public UIntPtr PeakProcessMemoryUsed; public UIntPtr PeakJobMemoryUsed; }

        private static IntPtr CreateKillJob()
        {
            IntPtr h = CreateJobObject(IntPtr.Zero, null);
            if (h == IntPtr.Zero) { return IntPtr.Zero; }
            ExtendedLimit info = new ExtendedLimit();
            info.Basic.LimitFlags = 0x2000;                 // JOB_OBJECT_LIMIT_KILL_ON_JOB_CLOSE
            int size = Marshal.SizeOf(typeof(ExtendedLimit));
            IntPtr mem = Marshal.AllocHGlobal(size);
            try { Marshal.StructureToPtr(info, mem, false); SetInformationJobObject(h, 9, mem, (uint)size); }
            finally { Marshal.FreeHGlobal(mem); }
            return h;
        }
    }

    internal static class Texts
    {
        public static Dictionary<string, string> For(string lang)
        {
            Dictionary<string, string> d = new Dictionary<string, string>();
            if (lang == "ar")
            {
                d["title"] = "منصة الحضور"; d["subtitle"] = "الخادم يعمل على هذا الحاسوب";
                d["starting"] = "جارٍ التشغيل…"; d["running"] = "المنصة تعمل"; d["err"] = "تعذر التشغيل"; d["err_start"] = "تعذر تشغيل الخادم. افتح السجل.";
                d["local"] = "على هذا الحاسوب"; d["lan"] = "على الشبكة (الهواتف والحواسيب الأخرى)";
                d["hint"] = "أعطِ عنوان الشبكة للموظفين ليفتحوه من هواتفهم. أبقِ هذا البرنامج يعمل ما دمت تريد المنصة متاحة للجميع.";
                d["open"] = "فتح المنصة"; d["open_short"] = "فتح"; d["gate"] = "كاميرا الدخول (الحارس)"; d["copy"] = "نسخ"; d["copied"] = "تم ✓";
                d["autostart"] = "تشغيل المنصة مع بدء Windows"; d["restart"] = "إعادة التشغيل"; d["log"] = "السجل"; d["quit"] = "إيقاف المنصة";
                d["fw_ok"] = "✓ الأجهزة الأخرى تستطيع الاتصال (جدار الحماية مفتوح)"; d["fw_no"] = "⚠ الهواتف والحواسيب الأخرى قد لا تستطيع الاتصال: جدار حماية Windows يمنعها."; d["fw_allow"] = "السماح للأجهزة الأخرى (يطلب إذن المدير)";
                d["no_network"] = "لا توجد شبكة"; d["hidden"] = "البرنامج يعمل في الخلفية. انقر على الأيقونة لفتح المنصة.";
                d["quit_confirm"] = "إيقاف المنصة؟ سيتوقف الجميع (الهواتف وكاميرا الدخول) عن استعمالها."; d["restarting"] = "الخادم توقف وتتم إعادة تشغيله…"; d["window"] = "إظهار النافذة";
                d["err_php"] = "لم أجد PHP. ثبّت XAMPP أو اكتب مسار php.exe في الملف launcher.ini."; d["err_port"] = "المنفذ {0} مستعمل من برنامج آخر. غيّره في launcher.ini (port=8081).";
            }
            else if (lang == "fr")
            {
                d["title"] = "Plateforme de présence"; d["subtitle"] = "Le serveur tourne sur cet ordinateur";
                d["starting"] = "Démarrage…"; d["running"] = "La plateforme fonctionne"; d["err"] = "Démarrage impossible"; d["err_start"] = "Le serveur n’a pas pu démarrer. Ouvrez le journal.";
                d["local"] = "Sur cet ordinateur"; d["lan"] = "Sur le réseau (téléphones, autres ordinateurs)";
                d["hint"] = "Donnez l’adresse du réseau aux employés pour l’ouvrir depuis leur téléphone. Laissez ce programme ouvert tant que la plateforme doit être disponible.";
                d["open"] = "Ouvrir la plateforme"; d["open_short"] = "Ouvrir"; d["gate"] = "Caméra d’entrée (gardien)"; d["copy"] = "Copier"; d["copied"] = "Copié ✓";
                d["autostart"] = "Démarrer avec Windows"; d["restart"] = "Redémarrer"; d["log"] = "Journal"; d["quit"] = "Arrêter";
                d["fw_ok"] = "✓ Les autres appareils peuvent se connecter (pare-feu ouvert)"; d["fw_no"] = "⚠ Téléphones et autres ordinateurs risquent de ne pas pouvoir se connecter : le pare-feu Windows les bloque."; d["fw_allow"] = "Autoriser les autres appareils (demande l’accord de l’administrateur)";
                d["no_network"] = "Pas de réseau"; d["hidden"] = "Le programme tourne en arrière-plan. Cliquez sur l’icône pour ouvrir la plateforme.";
                d["quit_confirm"] = "Arrêter la plateforme ? Tout le monde (téléphones, caméra d’entrée) ne pourra plus l’utiliser."; d["restarting"] = "Le serveur s’est arrêté, redémarrage…"; d["window"] = "Afficher la fenêtre";
                d["err_php"] = "PHP est introuvable. Installez XAMPP ou écrivez le chemin de php.exe dans launcher.ini."; d["err_port"] = "Le port {0} est utilisé par un autre programme. Changez-le dans launcher.ini (port=8081).";
            }
            else
            {
                d["title"] = "Attendance platform"; d["subtitle"] = "The server runs on this computer";
                d["starting"] = "Starting…"; d["running"] = "The platform is running"; d["err"] = "Could not start"; d["err_start"] = "The server could not start. Open the log.";
                d["local"] = "On this computer"; d["lan"] = "On the network (phones, other computers)";
                d["hint"] = "Give the network address to the employees to open it from their phones. Keep this program running as long as the platform must be available.";
                d["open"] = "Open the platform"; d["open_short"] = "Open"; d["gate"] = "Entrance camera (guard)"; d["copy"] = "Copy"; d["copied"] = "Copied ✓";
                d["autostart"] = "Start with Windows"; d["restart"] = "Restart"; d["log"] = "Log"; d["quit"] = "Stop";
                d["fw_ok"] = "✓ Other devices can connect (firewall open)"; d["fw_no"] = "⚠ Phones and other computers may not be able to connect: the Windows firewall blocks them."; d["fw_allow"] = "Allow other devices (asks for the administrator's consent)";
                d["no_network"] = "No network"; d["hidden"] = "The program keeps running in the background. Click the icon to open the platform.";
                d["quit_confirm"] = "Stop the platform? Everybody (phones, entrance camera) will no longer be able to use it."; d["restarting"] = "The server stopped, restarting…"; d["window"] = "Show the window";
                d["err_php"] = "PHP was not found. Install XAMPP or write the path of php.exe in launcher.ini."; d["err_port"] = "Port {0} is used by another program. Change it in launcher.ini (port=8081).";
            }
            return d;
        }
    }
}
