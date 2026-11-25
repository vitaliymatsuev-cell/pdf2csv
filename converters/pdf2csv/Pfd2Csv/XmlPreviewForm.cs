using System.Text;

namespace Pfd2Csv;

public class XmlPreviewForm : Form
{
    private readonly TextBox _xmlBox;
    private readonly Label _statusLabel;
    private readonly string _fileName;
    private readonly ToolTip _toolTip = new();
    private string _savedFilePath = "";

    /// <summary>Полный путь к файлу, сохранённому через диалог (пусто, если не сохраняли).</summary>
    public string SavedFilePath => _savedFilePath;

    public XmlPreviewForm(string xml, int count, string fileName = "order.xml")
    {
        _fileName = fileName;
        Text = "\u0413\u043e\u0442\u043e\u0432\u044b\u0439 XML";
        Size = new Size(760, 560);
        MinimumSize = new Size(520, 340);
        StartPosition = FormStartPosition.CenterParent;
        MinimizeBox = false;
        ShowInTaskbar = false;
        Icon = SystemIcons.Application;

        _xmlBox = new TextBox
        {
            Multiline = true,
            ReadOnly = true,
            ScrollBars = ScrollBars.Both,
            WordWrap = false,
            Dock = DockStyle.Fill,
            Font = new Font("Consolas", 9.5f),
            BackColor = Color.White,
            BorderStyle = BorderStyle.FixedSingle
        };

        var bottom = new Panel
        {
            Dock = DockStyle.Bottom,
            Height = 46
        };

        _statusLabel = new Label
        {
            Dock = DockStyle.Left,
            Width = 360,
            TextAlign = ContentAlignment.MiddleLeft,
            Font = new Font("Segoe UI", 8.5f),
            Padding = new Padding(6, 0, 0, 0)
        };

        var flow = new FlowLayoutPanel
        {
            Dock = DockStyle.Fill,
            FlowDirection = FlowDirection.RightToLeft,
            WrapContents = false,
            Padding = new Padding(0, 8, 8, 0)
        };

        var closeBtn = MakeButton("\u0417\u0430\u043a\u0440\u044b\u0442\u044c", Color.FromArgb(90, 90, 90));
        closeBtn.Click += (_, _) => Close();

        var saveBtn = MakeButton("\u0421\u043e\u0445\u0440\u0430\u043d\u0438\u0442\u044c...", Color.FromArgb(46, 125, 50));
        saveBtn.Click += OnSaveClick;

        var copyBtn = MakeButton("\u041a\u043e\u043f\u0438\u0440\u043e\u0432\u0430\u0442\u044c", Color.FromArgb(0, 120, 215));
        copyBtn.Click += OnCopyClick;

        flow.Controls.Add(closeBtn);
        flow.Controls.Add(saveBtn);
        flow.Controls.Add(copyBtn);

        bottom.Controls.Add(flow);
        bottom.Controls.Add(_statusLabel);

        SuspendLayout();
        Controls.Add(_xmlBox);
        Controls.Add(bottom);
        ResumeLayout(false);

        _xmlBox.Text = xml;
        _statusLabel.ForeColor = Color.FromArgb(60, 60, 60);
        _statusLabel.Text = $"\u043f\u043e\u0437\u0438\u0446\u0438\u0439: {count}";

        // Click on the green "Сохранено: <file>" label copies the full path to clipboard
        _statusLabel.Click += (_, _) => CopySavedPathToClipboard();
    }

    private void CopySavedPathToClipboard()
    {
        if (_savedFilePath.Length == 0 || !File.Exists(_savedFilePath))
            return;
        try
        {
            Clipboard.SetText(_savedFilePath);
            _statusLabel.Text = $"\u0421\u043e\u0445\u0440\u0430\u043d\u0435\u043d\u043e: {Path.GetFileName(_savedFilePath)} \u2014 \u043f\u0443\u0442\u044c \u0441\u043a\u043e\u043f\u0438\u0440\u043e\u0432\u0430\u043d";
        }
        catch
        {
            _statusLabel.ForeColor = Color.Red;
            _statusLabel.Text = "\u041e\u0448\u0438\u0431\u043a\u0430 \u043a\u043e\u043f\u0438\u0440\u043e\u0432\u0430\u043d\u0438\u044f \u0432 \u0431\u0443\u0444\u0435\u0440 \u043e\u0431\u043c\u0435\u043d\u0430";
        }
    }

    private static Button MakeButton(string text, Color back) => new()
    {
        Text = text,
        Width = 130,
        Height = 30,
        FlatStyle = FlatStyle.Flat,
        BackColor = back,
        ForeColor = Color.White,
        Font = new Font("Segoe UI", 9f, FontStyle.Bold),
        Cursor = Cursors.Hand,
        Margin = new Padding(8, 0, 0, 0)
    };

    private void OnCopyClick(object? sender, EventArgs e)
    {
        if (_xmlBox.TextLength == 0)
            return;

        try
        {
            Clipboard.SetText(_xmlBox.Text);
            _statusLabel.ForeColor = Color.Green;
            _statusLabel.Text = "\u0421\u043a\u043e\u043f\u0438\u0440\u043e\u0432\u0430\u043d\u043e \u0432 \u0431\u0443\u0444\u0435\u0440 \u043e\u0431\u043c\u0435\u043d\u0430";
        }
        catch (Exception ex)
        {
            _statusLabel.ForeColor = Color.Red;
            _statusLabel.Text = $"\u041e\u0448\u0438\u0431\u043a\u0430: {ex.Message}";
        }
    }

    private void OnSaveClick(object? sender, EventArgs e)
    {
        using var dlg = new SaveFileDialog
        {
            Filter = "XML files (*.xml)|*.xml|All files (*.*)|*.*",
            FileName = _fileName,
            Title = "\u0421\u043e\u0445\u0440\u0430\u043d\u0438\u0442\u044c XML"
        };
        if (dlg.ShowDialog(this) != DialogResult.OK)
            return;

        try
        {
            File.WriteAllText(dlg.FileName, _xmlBox.Text, new UTF8Encoding(false));
            _savedFilePath = Path.GetFullPath(dlg.FileName);
            _statusLabel.ForeColor = Color.Green;
            _statusLabel.Cursor = Cursors.Hand;
            _statusLabel.Text = $"\u0421\u043e\u0445\u0440\u0430\u043d\u0435\u043d\u043e: {Path.GetFileName(_savedFilePath)}";
            _toolTip.SetToolTip(_statusLabel, "\u041d\u0430\u0436\u043c\u0438\u0442\u0435, \u0447\u0442\u043e\u0431\u044b \u0441\u043a\u043e\u043f\u0438\u0440\u043e\u0432\u0430\u0442\u044c \u043f\u043e\u043b\u043d\u044b\u0439 \u043f\u0443\u0442\u044c \u043a \u0444\u0430\u0439\u043b\u0443");
        }
        catch (Exception ex)
        {
            _statusLabel.ForeColor = Color.Red;
            _statusLabel.Text = $"\u041e\u0448\u0438\u0431\u043a\u0430: {ex.Message}";
        }
    }
}
