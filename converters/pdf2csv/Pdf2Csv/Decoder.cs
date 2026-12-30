using UglyToad.PdfPig.Content;
using ZXing;

namespace Pdf2Csv;

public static class Decoder
{
    private const double RectThreshold = 3.0;
    private const int Scale = 12;
    private const int Quiet = 3;

    public record DecodeResult(string[] Values, int Pages, int Decoded, int Failed);

    public static DecodeResult DecodeFile(string pdfPath)
    {
        var values = new List<string>();
        using var doc = UglyToad.PdfPig.PdfDocument.Open(pdfPath);
        int total = doc.NumberOfPages;

        for (int i = 1; i <= total; i++)
        {
            var page = doc.GetPage(i);
            var rects = ExtractRects(page);
            if (rects.Count == 0)
            {
                values.Add("NO_DATA");
                continue;
            }

            var value = DecodeRects(rects);
            values.Add(value ?? "DECODE_FAIL");
        }

        int failed = values.Count(v => v == "DECODE_FAIL" || v == "NO_DATA" || v == "NO_MODULES");
        return new DecodeResult(values.ToArray(), total, total - failed, failed);
    }

    private static List<Rect> ExtractRects(Page page)
    {
        var rects = new List<Rect>();
        foreach (var path in page.ExperimentalAccess.Paths)
        {
            if (!path.IsFilled) continue;
            foreach (var sub in path)
            {
                double minX = double.MaxValue, maxX = double.MinValue,
                       minY = double.MaxValue, maxY = double.MinValue;
                bool any = false;

                foreach (var cmd in SubCommands(sub))
                {
                    var pt = GetPoint(cmd);
                    if (pt.HasValue)
                    {
                        any = true;
                        minX = Math.Min(minX, pt.Value.X);
                        maxX = Math.Max(maxX, pt.Value.X);
                        minY = Math.Min(minY, pt.Value.Y);
                        maxY = Math.Max(maxY, pt.Value.Y);
                    }
                }

                if (any)
                {
                    rects.Add(new Rect
                    {
                        X0 = minX,
                        Top = page.Height - maxY,
                        Width = maxX - minX,
                        Height = maxY - minY
                    });
                }
            }
        }
        return rects;
    }

    private static IEnumerable<object> SubCommands(object sub)
    {
        var cmdsProp = sub.GetType().GetProperty("Commands");
        if (cmdsProp == null) yield break;
        var cmds = cmdsProp.GetValue(sub) as System.Collections.IEnumerable;
        if (cmds == null) yield break;
        foreach (var c in cmds) yield return c;
    }

    private static (double X, double Y)? GetPoint(object cmd)
    {
        var name = cmd.GetType().Name;
        if (name == "Move")
        {
            var loc = ((dynamic)cmd).Location;
            return ((double)loc.X, (double)loc.Y);
        }
        if (name == "Line")
        {
            var to = ((dynamic)cmd).To;
            return ((double)to.X, (double)to.Y);
        }
        return null;
    }

    private static string? DecodeRects(List<Rect> allRects)
    {
        var smallRects = allRects.Where(r => r.Width < RectThreshold).ToList();
        if (smallRects.Count == 0) return "NO_MODULES";

        var xs = smallRects.Select(r => Math.Round(r.X0, 2))
            .Distinct().OrderBy(v => v).ToList();
        var ys = smallRects.Select(r => Math.Round(r.Top, 2))
            .Distinct().OrderBy(v => v).ToList();

        var xmap = new Dictionary<double, int>(xs.Count);
        var ymap = new Dictionary<double, int>(ys.Count);
        for (int i = 0; i < xs.Count; i++) xmap[xs[i]] = i;
        for (int i = 0; i < ys.Count; i++) ymap[ys[i]] = i;

        int nc = xs.Count, nr = ys.Count;
        var mat = new bool[nr, nc];
        foreach (var r in smallRects)
        {
            double rx = Math.Round(r.X0, 2);
            double ry = Math.Round(r.Top, 2);
            if (xmap.TryGetValue(rx, out int ci) && ymap.TryGetValue(ry, out int ri))
                mat[ri, ci] = true;
        }

        int H = (nr + 2 * Quiet) * Scale;
        int W = (nc + 2 * Quiet) * Scale;
        var pixels = new byte[W * H];
        Array.Fill(pixels, (byte)255);

        for (int r = 0; r < nr; r++)
            for (int c = 0; c < nc; c++)
                if (mat[r, c])
                    for (int dy = 0; dy < Scale; dy++)
                        for (int dx = 0; dx < Scale; dx++)
                        {
                            int y = (r + Quiet) * Scale + dy;
                            int x = (c + Quiet) * Scale + dx;
                            pixels[y * W + x] = 0;
                        }

        var ls = new RGBLuminanceSource(pixels, W, H, RGBLuminanceSource.BitmapFormat.Gray8);
        var reader = new BarcodeReader<RGBLuminanceSource>(l => l)
        {
            AutoRotate = true
        };
        reader.Options.TryHarder = true;
        reader.Options.TryInverted = true;
        reader.Options.PossibleFormats = new List<BarcodeFormat> { BarcodeFormat.DATA_MATRIX };

        var result = reader.Decode(ls);
        var text = result?.Text;
        if (text != null && text.Length > 0 && text[0] == '\u001D')
            text = text.Substring(1);
        return text;
    }

    private class Rect
    {
        public double X0, Top, Width, Height;
    }
}
