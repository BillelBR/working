# Draws the icon of the launcher (violet rounded square with a clock) and saves it as desktop\app.ico (PNG sizes 16 to 256).
Add-Type -AssemblyName System.Drawing
$sizes = 16, 32, 48, 64, 128, 256
$pngs = @()
foreach ($s in $sizes) {
  $bmp = New-Object System.Drawing.Bitmap $s, $s
  $g = [System.Drawing.Graphics]::FromImage($bmp)
  $g.SmoothingMode = 'AntiAlias'
  $g.Clear([System.Drawing.Color]::Transparent)
  $k = $s / 64.0
  $path = New-Object System.Drawing.Drawing2D.GraphicsPath
  $r = 15 * $k; $x = 2 * $k; $w = 60 * $k
  $path.AddArc($x, $x, 2 * $r, 2 * $r, 180, 90); $path.AddArc($x + $w - 2 * $r, $x, 2 * $r, 2 * $r, 270, 90)
  $path.AddArc($x + $w - 2 * $r, $x + $w - 2 * $r, 2 * $r, 2 * $r, 0, 90); $path.AddArc($x, $x + $w - 2 * $r, 2 * $r, 2 * $r, 90, 90); $path.CloseFigure()
  $brush = New-Object System.Drawing.Drawing2D.LinearGradientBrush (New-Object System.Drawing.Rectangle 0, 0, $s, $s), ([System.Drawing.Color]::FromArgb(122, 99, 255)), ([System.Drawing.Color]::FromArgb(74, 51, 220)), 45.0
  $g.FillPath($brush, $path)
  $pen = New-Object System.Drawing.Pen ([System.Drawing.Color]::White), (5 * $k)
  $pen.StartCap = 'Round'; $pen.EndCap = 'Round'
  $g.DrawEllipse($pen, 16 * $k, 16 * $k, 32 * $k, 32 * $k)
  $g.DrawLine($pen, 32 * $k, 24 * $k, 32 * $k, 33 * $k); $g.DrawLine($pen, 32 * $k, 33 * $k, 39 * $k, 37 * $k)
  $ms = New-Object System.IO.MemoryStream
  $bmp.Save($ms, [System.Drawing.Imaging.ImageFormat]::Png)
  $pngs += , $ms.ToArray()
  $g.Dispose(); $bmp.Dispose()
}
$out = New-Object System.IO.MemoryStream
$bw = New-Object System.IO.BinaryWriter $out
$bw.Write([uint16]0); $bw.Write([uint16]1); $bw.Write([uint16]$sizes.Count)
$offset = 6 + 16 * $sizes.Count
for ($i = 0; $i -lt $sizes.Count; $i++) {
  $s = $sizes[$i]; $dim = if ($s -ge 256) { 0 } else { $s }
  $bw.Write([byte]$dim); $bw.Write([byte]$dim); $bw.Write([byte]0); $bw.Write([byte]0); $bw.Write([uint16]1); $bw.Write([uint16]32)
  $bw.Write([uint32]$pngs[$i].Length); $bw.Write([uint32]$offset); $offset += $pngs[$i].Length
}
foreach ($p in $pngs) { $bw.Write($p) }
$bw.Flush()
[System.IO.File]::WriteAllBytes((Join-Path $PSScriptRoot 'app.ico'), $out.ToArray())
