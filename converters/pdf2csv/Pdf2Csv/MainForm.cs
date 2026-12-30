using System.Diagnostics;
using System.IO.Compression;
using System.Net;
using System.Text;
using System.Text.RegularExpressions;
using System.Xml;
using System.Xml.Linq;
using System.Xml.Schema;

namespace Pdf2Csv;

public partial class MainForm : Form
{
    private readonly Label _titleLabel;
    private readonly Button _openBtn;
    private readonly Button _openCsvBtn;
    private readonly Label _statusLabel;
    private readonly TextBox _logBox;
    private readonly Panel _inputPanel;
    private readonly TextBox _inputBox;
    private readonly CtrlEditComboBox _templateIdCombo;
    private bool _templateIdsEdited = false;
    private bool _pxValuesEdited = false;
    private readonly List<(string Id, string Group, string Name)> _templateList = new();
    private readonly CheckBox _zeroGtinBox;
    private readonly CheckBox _ncCheckBox;
    private readonly CtrlEditComboBox _pxValueCombo;
    private readonly Button _genXmlBtn;
    private readonly Button _updateBtn;
    private readonly GroupBox _fieldsBox;
    private readonly Label _templateIdHint;
    private readonly Label _saveStatusLabel;
    private string _savedFilePath = "";
    private readonly Dictionary<string, Control> _fieldControls = new();
    private readonly List<(string Inn, string Supplier)> _innList = new();
    private readonly ToolTip _toolTip = new();
    private readonly HttpClient _httpClient;
    private string _lastCsvPath = "";

    // Startup update check: subtle periodic blink of the Update button when a newer build exists
    private readonly System.Windows.Forms.Timer _updateBlinkTimer = new() { Interval = 2000 };
    private bool _updateBlinkHighlight;
    private string _currentVersion = "0.0.010";
    private static readonly Color UpdateButtonColor = Color.FromArgb(41, 128, 185);
    private static readonly Color UpdateAvailableColor = Color.FromArgb(46, 125, 50);
    private static readonly Color UpdateErrorColor = Color.FromArgb(192, 57, 43);

    private static readonly string[] ProductGroups =
    {
        "lp", "shoes", "tobacco", "perfumery", "tires", "electronics", "pharma",
        "milk", "bicycle", "wheelchairs", "otp", "water", "beer", "ncp", "bio",
        "antiseptic", "petfood", "seafood", "nabeer", "softdrinks", "toys",
        "titan", "radio", "vegetableoil", "chemistry", "opticfiber", "conserve",
        "vetpharma", "grocery"
    };

    private static readonly string[] Cre5 = { "SELF_MADE", "CEM", "CM", "CL", "CA" };
    private static readonly string[] Cre4 = { "SELF_MADE", "CEM", "CM", "CL" };
    private static readonly string[] CisUbs = { "UNIT", "BUNDLE", "SET" };
    private static readonly string[] CisUgs = { "UNIT", "GROUP", "SET" };
    private static readonly string[] CisUg = { "UNIT", "GROUP" };
    private static readonly string[] CisUs = { "UNIT", "SET" };
    private static readonly string[] Pay12 = { "1", "2" };
    private static readonly string[] NoVals = Array.Empty<string>();

    private sealed record GroupSpec(
        string[] TemplateIds, string[] Cis, bool HasProducer,
        string[] Release, string[] Create, bool HasPayment);

    private static readonly (string Key, string Title, string Def, string[] Options)[] XmlFields =
    {
        ("productGroup", "productGroup", "radio", ProductGroups),
        ("paymentType", "paymentType", "1", Pay12),
        ("releaseMethodType", "releaseMethodType", "REAPPLY",
            new[] { "PRODUCTION", "IMPORT", "REMAINS", "CROSSBORDER", "REMARK", "COMMISSION", "REAPPLY" }),
        ("createMethodType", "createMethodType", "SELF_MADE",
            new[] { "SELF_MADE", "CEM", "CM", "CL", "CA" }),
        ("productionOrderId", "productionOrderId", "", NoVals),
        ("serialNumberType", "serialNumberType", "OPERATOR",
            new[] { "SELF_MADE", "OPERATOR" }),
        ("cisType", "cisType", "UNIT", CisUgs),
        ("producer", "producer (\u0418\u041d\u041d \u0432\u043b\u0430\u0434\u0435\u043b\u044c\u0446\u0430 \u043a\u0430\u0440\u0442\u043e\u0447\u043a\u0438)", "", NoVals)
    };

    // группа -> спецификация по заказ_кодов_маркировки.xsd (допустимые значения зависят от группы)
    private static readonly Dictionary<string, GroupSpec> GroupSpecs =
        new(StringComparer.Ordinal)
    {
        ["lp"] = new(new[] { "10", "35" }, CisUbs, true,
            new[] { "PRODUCTION", "IMPORT", "REMARK", "REMAINS", "CROSSBORDER", "COMMISSION" }, Cre5, false),
        ["shoes"] = new(new[] { "1", "35" }, NoVals, true,
            new[] { "PRODUCTION", "IMPORT", "REMARK", "CROSSBORDER", "COMMISSION" }, Cre5, false),
        ["electronics"] = new(new[] { "8", "35" }, CisUbs, true,
            new[] { "PRODUCTION", "IMPORT", "REMARK", "CROSSBORDER" }, Cre5, false),
        ["tires"] = new(new[] { "7", "35" }, NoVals, true,
            new[] { "PRODUCTION", "IMPORT", "REMARK", "CROSSBORDER" }, Cre5, false),
        ["perfumery"] = new(new[] { "9", "35" }, CisUbs, true,
            new[] { "PRODUCTION", "IMPORT", "REMARK", "CROSSBORDER" }, Cre5, false),
        ["bicycle"] = new(new[] { "11", "35" }, CisUg, true,
            new[] { "PRODUCTION", "IMPORT", "REMARK", "REAPPLY" }, Cre5, true),
        ["wheelchairs"] = new(new[] { "12", "35" }, CisUgs, true,
            new[] { "PRODUCTION", "IMPORT", "REMARK", "REMAINS" }, Cre5, true),
        ["milk"] = new(new[] { "20" }, CisUgs, true,
            new[] { "PRODUCTION", "IMPORT", "CROSSBORDER" }, Cre4, true),
        ["tobacco"] = new(new[] { "3", "4" }, NoVals, true, NoVals, NoVals, false),
        ["pharma"] = new(new[] { "5" }, NoVals, true, NoVals, NoVals, true),
        ["otp"] = new(new[] { "14", "15" }, CisUg, true,
            new[] { "PRODUCTION", "IMPORT" }, new[] { "SELF_MADE" }, false),
        ["water"] = new(new[] { "16", "35" }, CisUg, true,
            new[] { "PRODUCTION", "IMPORT", "REMARK" }, Cre4, true),
        ["beer"] = new(new[] { "18" }, CisUg, true,
            new[] { "PRODUCTION", "IMPORT", "REAPPLY", "CROSSBORDER" }, Cre5, true),
        ["ncp"] = new(new[] { "21", "22" }, CisUgs, true,
            new[] { "PRODUCTION", "IMPORT" }, NoVals, false),
        ["bio"] = new(new[] { "23", "30" }, CisUgs, true,
            new[] { "PRODUCTION", "IMPORT", "REMARK", "REAPPLY" }, Cre4, true),
        ["antiseptic"] = new(new[] { "25", "31" }, CisUgs, true,
            new[] { "PRODUCTION", "IMPORT", "REMAINS", "REMARK" }, Cre4, true),
        ["petfood"] = new(new[] { "26", "41" }, CisUgs, true,
            new[] { "PRODUCTION", "IMPORT" }, Cre4, true),
        ["seafood"] = new(new[] { "27", "38" }, CisUgs, true,
            new[] { "PRODUCTION", "IMPORT" }, Cre4, true),
        ["nabeer"] = new(new[] { "28" }, CisUgs, true,
            new[] { "PRODUCTION", "IMPORT", "REMARK" }, Cre4, true),
        ["softdrinks"] = new(new[] { "29" }, CisUgs, true,
            new[] { "PRODUCTION", "IMPORT" }, Cre4, true),
        ["toys"] = new(new[] { "34", "59" }, CisUgs, true,
            new[] { "PRODUCTION", "IMPORT", "REAPPLY" }, Cre4, true),
        ["titan"] = new(new[] { "39" }, CisUs, true,
            new[] { "PRODUCTION" }, new[] { "SELF_MADE" }, false),
        ["radio"] = new(new[] { "36", "37" }, CisUgs, true,
            new[] { "PRODUCTION", "IMPORT", "REAPPLY" }, Cre4, true),
        ["vegetableoil"] = new(new[] { "40", "51" }, CisUgs, true,
            new[] { "PRODUCTION", "IMPORT" }, Cre4, true),
        ["chemistry"] = new(new[] { "46", "47" }, CisUgs, true,
            new[] { "PRODUCTION", "IMPORT", "REAPPLY" }, Cre4, true),
        ["opticfiber"] = new(new[] { "44", "45" }, CisUg, true,
            new[] { "PRODUCTION", "IMPORT" }, Cre4, false),
        ["conserve"] = new(new[] { "48", "49" }, CisUgs, true,
            new[] { "PRODUCTION", "IMPORT" }, Cre4, true),
        ["vetpharma"] = new(new[] { "50" }, CisUg, true,
            new[] { "PRODUCTION", "IMPORT", "REMARK" }, Cre4, true),
        ["grocery"] = new(new[] { "42", "43" }, CisUgs, true,
            new[] { "PRODUCTION", "IMPORT" }, Cre4, true)
    };

    public MainForm()
    {
        string version = ReadCurrentVersion();
        _currentVersion = version;

        Text = $"PDF \u2192 CSV v{version}";
        Size = new Size(860, 700);
        MinimumSize = new Size(640, 600);
        StartPosition = FormStartPosition.CenterScreen;
        AllowDrop = true;
        Icon = System.Drawing.Icon.ExtractAssociatedIcon(Application.ExecutablePath);

        LoadInnList();

        _httpClient = new HttpClient
        {
            Timeout = TimeSpan.FromSeconds(60)
        };
        _httpClient.DefaultRequestHeaders.UserAgent.ParseAdd("Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36");
        _httpClient.DefaultRequestHeaders.Add("Accept-Language", "ru-RU,ru;q=0.9,en-US;q=0.8,en;q=0.7");

        _titleLabel = new Label
        {
            Text = "PDF \u2192 CSV \u043a\u043e\u043d\u0432\u0435\u0440\u0442\u0435\u0440 DataMatrix",
            Dock = DockStyle.Top,
            Height = 28,
            TextAlign = ContentAlignment.MiddleCenter,
            Font = new Font("Segoe UI", 9f, FontStyle.Bold)
        };

        _openBtn = new Button
        {
            Text = "\u041e\u0442\u043a\u0440\u044b\u0442\u044c PDF...",
            Dock = DockStyle.Top,
            Height = 32,
            FlatStyle = FlatStyle.Flat,
            BackColor = Color.FromArgb(0, 120, 215),
            ForeColor = Color.White,
            Font = new Font("Segoe UI", 9f, FontStyle.Bold),
            Cursor = Cursors.Hand
        };
        _openBtn.Click += OnOpenClick;

        _openCsvBtn = new Button
        {
            Text = "\u041e\u0442\u043a\u0440\u044b\u0442\u044c CSV",
            Dock = DockStyle.Top,
            Height = 28,
            FlatStyle = FlatStyle.Flat,
            BackColor = Color.FromArgb(46, 125, 50),
            ForeColor = Color.White,
            Font = new Font("Segoe UI", 9f, FontStyle.Bold),
            Cursor = Cursors.Hand,
            Visible = false
        };
        _openCsvBtn.Click += OnOpenCsvClick;

        _statusLabel = new Label
        {
            Text = "\u041f\u0435\u0440\u0435\u0442\u0430\u0449\u0438\u0442\u0435 PDF \u0444\u0430\u0439\u043b \u0441\u044e\u0434\u0430 \u0438\u043b\u0438 \u043d\u0430\u0436\u043c\u0438\u0442\u0435 \u00ab\u041e\u0442\u043a\u0440\u044b\u0442\u044c\u00bb",
            Dock = DockStyle.Top,
            Height = 22,
            Font = new Font("Segoe UI", 8.5f, FontStyle.Bold),
            BackColor = Color.Gray,
            ForeColor = Color.White,
            TextAlign = ContentAlignment.MiddleCenter
        };

        _saveStatusLabel = new Label
        {
            Text = "",
            Dock = DockStyle.Bottom,
            Height = 22,
            Font = new Font("Segoe UI", 8.5f),
            BackColor = Color.FromArgb(46, 125, 50),
            ForeColor = Color.White,
            TextAlign = ContentAlignment.MiddleLeft,
            Padding = new Padding(10, 0, 0, 0),
            Cursor = Cursors.Hand
        };
        _toolTip.SetToolTip(_saveStatusLabel, "\u041d\u0430\u0436\u043c\u0438\u0442\u0435, \u0447\u0442\u043e\u0431\u044b \u0441\u043a\u043e\u043f\u0438\u0440\u043e\u0432\u0430\u0442\u044c \u043f\u043e\u043b\u043d\u044b\u0439 \u043f\u0443\u0442\u044c \u043a \u0444\u0430\u0439\u043b\u0443");
        _saveStatusLabel.Click += (_, _) =>
        {
            if (!string.IsNullOrEmpty(_savedFilePath) && File.Exists(_savedFilePath))
            {
                try { Clipboard.SetText(_savedFilePath); }
                catch { }
                _saveStatusLabel.Text = $"\u0421\u043e\u0445\u0440\u0430\u043d\u0435\u043d\u043e: {Path.GetFileName(_savedFilePath)} \u2014 \u043a\u043e\u043f\u0438\u0440\u043e\u0432\u0430\u043d\u043e";
            }
        };
        _saveStatusLabel.Visible = false;

        _inputPanel = new Panel
        {
            Dock = DockStyle.Top,
            Height = 116
        };

        _genXmlBtn = new Button
        {
            Text = "\u0421\u0444\u043e\u0440\u043c\u0438\u0440\u043e\u0432\u0430\u0442\u044c XML",
            Width = 160,
            Height = 28,
            FlatStyle = FlatStyle.Flat,
            BackColor = Color.FromArgb(230, 126, 34),
            ForeColor = Color.White,
            Font = new Font("Segoe UI", 9f, FontStyle.Bold),
            Cursor = Cursors.Hand,
            Margin = new Padding(12, 0, 0, 0)
        };
        _genXmlBtn.Click += OnGenerateXmlClick;

        _templateIdCombo = new CtrlEditComboBox
        {
            DropDownStyle = ComboBoxStyle.DropDownList,
            Width = 115,
            Height = 26,
            Font = new Font("Consolas", 9.5f),
            Margin = new Padding(6, 3, 0, 0)
        };
        _templateIdCombo.SelectedIndexChanged += (_, _) =>
        {
            int idx = _templateIdCombo.SelectedIndex;
            if (idx >= 0 && idx < _templateList.Count)
            {
                SetComboValue("productGroup", _templateList[idx].Group);
                UpdateTemplateHint();
            }
        };
        // Ctrl + Left click opens template_ids.csv for editing
        _templateIdCombo.OnCtrlClick = OpenTemplateIdsFile;
        _toolTip.SetToolTip(_templateIdCombo, "Ctrl+\u041b\u041a\u041c \u2014 \u043e\u0442\u043a\u0440\u044b\u0442\u044c template_ids.csv \u0434\u043b\u044f \u0440\u0435\u0434\u0430\u043a\u0442\u0438\u0440\u043e\u0432\u0430\u043d\u0438\u044f");

        _templateIdHint = new Label
        {
            Text = "templateId:",
            AutoSize = true,
            Font = new Font("Segoe UI", 8.5f, FontStyle.Bold),
            Margin = new Padding(4, 7, 0, 0)
        };

        _zeroGtinBox = new CheckBox
        {
            Text = "0 \u043f\u0435\u0440\u0435\u0434 gtin",
            AutoSize = true,
            Font = new Font("Segoe UI", 8.5f, FontStyle.Bold),
            Margin = new Padding(14, 7, 0, 0)
        };

        _ncCheckBox = new CheckBox
        {
            Text = "\u0421\u0432\u0435\u0440\u043a\u0430 \u0441 \u041d\u0426",
            AutoSize = true,
            Font = new Font("Segoe UI", 8.5f, FontStyle.Bold),
            Margin = new Padding(14, 7, 0, 0)
        };
        _toolTip.SetToolTip(_ncCheckBox, "\u041f\u0440\u043e\u0438\u0437\u0432\u0435\u0441\u0442\u0438 \u043f\u043e\u0438\u0441\u043a \u0438 \u0437\u0430\u043f\u043e\u043b\u043d\u0438\u0442\u044c \u041f\u0425 \u0438\u0437 \u041d\u0430\u0446\u0438\u043e\u043d\u0430\u043b\u044c\u043d\u043e\u0433\u043e \u041a\u0430\u0442\u0430\u043b\u043e\u0433\u0430");

        _pxValueCombo = new CtrlEditComboBox
        {
            DropDownStyle = ComboBoxStyle.DropDownList,
            Width = 45,
            Height = 26,
            Font = new Font("Consolas", 9.5f),
            Margin = new Padding(4, 3, 0, 0)
        };
        // Ctrl + Left click opens px_values.txt for editing
        _pxValueCombo.OnCtrlClick = OpenPxValuesFile;
        _toolTip.SetToolTip(_pxValueCombo, "\u041a\u043e\u043b\u0438\u0447\u0435\u0441\u0442\u0432\u043e \u0432 \u0443\u043f\u0430\u043a\u043e\u0432\u043a\u0435\r\nCtrl+\u041b\u041a\u041c \u2014 \u043e\u0442\u043a\u0440\u044b\u0442\u044c px_values.txt \u0434\u043b\u044f \u0440\u0435\u0434\u0430\u043a\u0442\u0438\u0440\u043e\u0432\u0430\u043d\u0438\u044f");
        LoadPxValues();

        _updateBtn = new Button
        {
            Text = "Update",
            Width = 60,
            Height = 28,
            FlatStyle = FlatStyle.Flat,
            BackColor = Color.FromArgb(41, 128, 185),
            ForeColor = Color.White,
            Font = new Font("Segoe UI", 9f, FontStyle.Bold),
            Cursor = Cursors.Hand,
            Margin = new Padding(6, 0, 0, 0)
        };
        _updateBtn.Click += OnUpdateClick;

        var idRow = new FlowLayoutPanel
        {
            Dock = DockStyle.Top,
            Height = 34,
            FlowDirection = FlowDirection.LeftToRight,
            WrapContents = false,
            Padding = new Padding(0, 2, 0, 0)
        };
        idRow.Controls.Add(_templateIdHint);
        idRow.Controls.Add(_templateIdCombo);
        idRow.Controls.Add(_zeroGtinBox);
        idRow.Controls.Add(_ncCheckBox);
        idRow.Controls.Add(_pxValueCombo);
        idRow.Controls.Add(_genXmlBtn);
        idRow.Controls.Add(_updateBtn);

        // When "Сверка с НЦ" is checked - hide/disable the manual value dropdown
        _ncCheckBox.CheckedChanged += (_, _) => UpdatePxComboState();
        UpdatePxComboState();

        _inputBox = new TextBox
        {
            Multiline = true,
            ScrollBars = ScrollBars.Vertical,
            Dock = DockStyle.Top,
            Height = 64,
            Font = new Font("Consolas", 9.5f),
            BorderStyle = BorderStyle.FixedSingle,
            AcceptsReturn = true,
            AcceptsTab = true
        };

        var inputLabel = new Label
        {
            Text = "\u0414\u0430\u043d\u043d\u044b\u0435: \u0410\u0440\u0442\u0438\u043a\u0443\u043b [\u043d\u0435\u043e\u0431\u044f\u0437\u0430\u0442\u0435\u043b\u0435\u043d];GTIN;\u041a\u043e\u043b-\u0432\u043e:",
            Dock = DockStyle.Top,
            Height = 18,
            Font = new Font("Segoe UI", 8.5f, FontStyle.Bold),
            Padding = new Padding(4, 0, 0, 0)
        };

        int fieldRows = (XmlFields.Length + 1) / 2;

        _fieldsBox = new GroupBox
        {
            Text = "  \u041f\u043e\u043b\u044f \u0437\u0430\u043a\u0430\u0437\u0430 ",
            Dock = DockStyle.Top,
            Height = 22 + fieldRows * 30,
            Font = new Font("Segoe UI", 8.5f),
            Padding = new Padding(6, 4, 6, 4)
        };

        var fieldsTable = new TableLayoutPanel
        {
            Dock = DockStyle.Fill,
            ColumnCount = 4,
            RowCount = fieldRows,
            Margin = new Padding(0),
            Padding = new Padding(0)
        };
        fieldsTable.ColumnStyles.Add(new ColumnStyle(SizeType.Percent, 27f));
        fieldsTable.ColumnStyles.Add(new ColumnStyle(SizeType.Percent, 27f));
        fieldsTable.ColumnStyles.Add(new ColumnStyle(SizeType.Percent, 27f));
        fieldsTable.ColumnStyles.Add(new ColumnStyle(SizeType.Percent, 23f));
        for (int r = 0; r < fieldRows; r++)
            fieldsTable.RowStyles.Add(new RowStyle(SizeType.Percent, 100f / fieldRows));

        for (int i = 0; i < XmlFields.Length; i++)
        {
            (string key, string title, string def, string[] options) = XmlFields[i];
            int row = i / 2;
            int col = (i % 2) * 2;

            var lbl = new Label
            {
                Text = title,
                Dock = DockStyle.Fill,
                TextAlign = ContentAlignment.MiddleLeft,
                Padding = new Padding(4, 0, 0, 0)
            };

            Control ctl;
            if (key == "producer")
            {
                var panel = new FlowLayoutPanel
                {
                    Dock = DockStyle.Fill,
                    FlowDirection = FlowDirection.LeftToRight,
                    WrapContents = false,
                    Margin = new Padding(0),
                    Padding = new Padding(0)
                };
                var cb = new CtrlEditComboBox
                {
                    Width = 150,
                    DropDownStyle = ComboBoxStyle.DropDown,
                    DropDownWidth = 360,
                    Font = new Font("Consolas", 9f),
                    AutoCompleteMode = AutoCompleteMode.SuggestAppend,
                    AutoCompleteSource = AutoCompleteSource.ListItems
                };
                foreach (var item in _innList)
                    cb.Items.Add($"{item.Inn} \u2014 {item.Supplier}");
                cb.Text = def;
                // Show only INN in text box after selection
                cb.SelectedIndexChanged += (s, e) =>
                {
                    if (cb.SelectedItem is string selected && selected.Contains("\u2014"))
                    {
                        cb.Text = selected.Split('\u2014')[0].Trim();
                    }
                };
                // Also clean up on Leave in case user typed or used autocomplete
                cb.Leave += (s, e) =>
                {
                    var text = cb.Text;
                    if (text.Contains("\u2014"))
                    {
                        cb.Text = text.Split('\u2014')[0].Trim();
                    }
                };
                panel.Controls.Add(cb);

                // Ctrl + Left click opens INN.txt for editing
                cb.OnCtrlClick = OpenInnFile;
                _toolTip.SetToolTip(cb, "Ctrl+\u041b\u041a\u041c \u2014 \u043e\u0442\u043a\u0440\u044b\u0442\u044c INN.txt \u0434\u043b\u044f \u0440\u0435\u0434\u0430\u043a\u0442\u0438\u0440\u043e\u0432\u0430\u043d\u0438\u044f");
                ctl = panel;
            }
            else if (options.Length > 0)
            {
                var cb = new ComboBox
                {
                    Dock = DockStyle.Fill,
                    DropDownStyle = ComboBoxStyle.DropDownList,
                    DropDownWidth = 360,
                    Font = new Font("Consolas", 9f)
                };
                Opt[] opts = ToOpts(options);
                cb.Items.AddRange(opts);
                foreach (var o in opts)
                {
                    if (o.Value == def)
                    {
                        cb.SelectedItem = o;
                        break;
                    }
                }
                ctl = cb;
            }
            else
            {
                ctl = new TextBox
                {
                    Dock = DockStyle.Fill,
                    Font = new Font("Consolas", 9f),
                    Text = def
                };
            }

            fieldsTable.Controls.Add(lbl, col, row);
            fieldsTable.Controls.Add(ctl, col + 1, row);
            _fieldControls[key] = ctl;
        }

        _fieldsBox.Controls.Add(fieldsTable);

        if (_fieldControls["productGroup"] is ComboBox pgCombo)
            pgCombo.SelectedIndexChanged += OnGroupChanged;
        ApplyGroupOptions(FieldText("productGroup"));
        UpdateTemplateHint();

        _logBox = new TextBox
        {
            Multiline = true,
            ReadOnly = true,
            ScrollBars = ScrollBars.Vertical,
            Dock = DockStyle.Fill,
            Font = new Font("Consolas", 8.5f),
            BackColor = Color.FromArgb(30, 30, 30),
            ForeColor = Color.FromArgb(220, 220, 220),
            BorderStyle = BorderStyle.FixedSingle
        };

        LoadTemplateList();

        // Reload lists when returning to the app after editing list files
        Activated += (_, _) =>
        {
            if (_templateIdsEdited)
            {
                _templateIdsEdited = false;
                LoadTemplateList();
                Log("Список templateId перезагружен из template_ids.csv");
            }
            if (_pxValuesEdited)
            {
                _pxValuesEdited = false;
                LoadPxValues();
                Log("Список ПХ перезагружен из px_values.txt");
            }
        };

        SuspendLayout();
        Controls.Add(_logBox);
        Controls.Add(_fieldsBox);
        _inputPanel.Controls.Add(idRow);
        _inputPanel.Controls.Add(_inputBox);
        _inputPanel.Controls.Add(inputLabel);
        Controls.Add(_inputPanel);
        Controls.Add(_statusLabel);
        Controls.Add(_saveStatusLabel);
        Controls.Add(_openCsvBtn);
        Controls.Add(_openBtn);
        Controls.Add(_titleLabel);
        ResumeLayout(false);

        DragEnter += (_, e) =>
        {
            e.Effect = e.Data?.GetDataPresent(DataFormats.FileDrop) == true
                ? DragDropEffects.Copy
                : DragDropEffects.None;
        };

        DragDrop += async (_, e) =>
        {
            var files = e.Data?.GetData(DataFormats.FileDrop) as string[];
            if (files is { Length: > 0 })
                await ProcessFiles(files);
        };

        _toolTip.SetToolTip(_updateBtn, "\u041f\u0440\u043e\u0432\u0435\u0440\u0438\u0442\u044c \u0438 \u0443\u0441\u0442\u0430\u043d\u043e\u0432\u0438\u0442\u044c \u043e\u0431\u043d\u043e\u0432\u043b\u0435\u043d\u0438\u0435");
        _updateBlinkTimer.Tick += (_, _) =>
        {
            _updateBlinkHighlight = !_updateBlinkHighlight;
            _updateBtn.BackColor = _updateBlinkHighlight ? UpdateAvailableColor : UpdateButtonColor;
        };

        // Check for a newer build on startup - no dialogs, only a subtle button blink
        Shown += async (_, _) => await CheckForNewVersionOnStartupAsync();
    }

    private async void OnOpenClick(object? sender, EventArgs e)
    {
        using var dlg = new OpenFileDialog
        {
            Filter = "PDF files (*.pdf)|*.pdf|All files (*.*)|*.*",
            Title = "\u0412\u044b\u0431\u0435\u0440\u0438\u0442\u0435 PDF \u0444\u0430\u0439\u043b",
            Multiselect = true
        };
        if (dlg.ShowDialog() == DialogResult.OK)
            await ProcessFiles(dlg.FileNames);
    }

    private void OnOpenCsvClick(object? sender, EventArgs e)
    {
        if (string.IsNullOrEmpty(_lastCsvPath) || !File.Exists(_lastCsvPath))
            return;

        var psi = new ProcessStartInfo
        {
            FileName = Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.Windows), "notepad.exe"),
            Arguments = $"\"{_lastCsvPath}\"",
            UseShellExecute = false
        };
        Process.Start(psi);
    }

    private void LoadTemplateList()
    {
        _templateList.Clear();
        _templateIdCombo.Items.Clear();
        string path = Path.Combine(AppContext.BaseDirectory, "template_ids.csv");
        if (!File.Exists(path))
        {
            _logBox.AppendText("\r\n\u041d\u0435 \u043d\u0430\u0439\u0434\u0435\u043d template_ids.csv \u2014 \u0441\u043f\u0438\u0441\u043e\u043a templateId \u043f\u0443\u0441\u0442\r\n");
            return;
        }

        List<string> lines = ReadLinesShared(path);
        if (lines.Count == 0)
        {
            _logBox.AppendText("\r\n\u041d\u0435 \u0443\u0434\u0430\u043b\u043e\u0441\u044c \u043f\u0440\u043e\u0447\u0438\u0442\u0430\u0442\u044c template_ids.csv (\u0444\u0430\u0439\u043b \u043c\u043e\u0436\u0435\u0442 \u0431\u044b\u0442\u044c \u043e\u0442\u043a\u0440\u044b\u0442 \u0432 \u0440\u0435\u0434\u0430\u043a\u0442\u043e\u0440\u0435)\r\n");
            return;
        }

        foreach (string raw in lines)
        {
            string line = raw.Trim();
            if (line.Length == 0)
                continue;
            string[] p = line.Split(';', StringSplitOptions.TrimEntries);
            if (p.Length < 4 || p[3] != "1" || p[1].Length == 0 || p[2].Length == 0)
                continue;
            _templateList.Add((p[2], p[1], p[0]));
            _templateIdCombo.Items.Add($"{p[2]} \u2014 {p[1]}");
        }

        if (_templateList.Count > 0)
        {
            int def = _templateList.FindIndex(e => e.Id == "36");
            _templateIdCombo.SelectedIndex = def >= 0 ? def : 0;
        }
    }

    private string FieldText(string key)
    {
        Control c = _fieldControls[key];
        if (c is FlowLayoutPanel flp)
            return flp.Controls.OfType<ComboBox>().FirstOrDefault()?.Text.Trim() ?? "";
        if (c is ComboBox cb)
            return cb.SelectedItem is Opt o ? o.Value : "";
        return ((TextBox)c).Text.Trim();
    }

    private void OnGroupChanged(object? sender, EventArgs e)
    {
        UpdateTemplateHint();
        ApplyGroupOptions(FieldText("productGroup"));
    }

    private void ApplyGroupOptions(string group)
    {
        if (!GroupSpecs.TryGetValue(group, out var spec))
            return;

        SetComboOptions("releaseMethodType", spec.Release, "REAPPLY");
        SetComboOptions("createMethodType", spec.Create, "SELF_MADE");
        SetComboOptions("cisType", spec.Cis, "UNIT");
        SetComboOptions("paymentType", spec.HasPayment ? Pay12 : NoVals, "1");
        if (_fieldControls.TryGetValue("producer", out var pctl))
        {
            var cb = (pctl as FlowLayoutPanel)?.Controls.OfType<ComboBox>().FirstOrDefault();
            if (cb != null) { cb.Enabled = spec.HasProducer; if (!spec.HasProducer) cb.Text = ""; }
        }
    }

    private void SetComboOptions(string key, string[] allowed, string preferred)
    {
        if (_fieldControls[key] is not ComboBox cb)
            return;

        string cur = FieldText(key);
        Opt[] opts = ToOpts(allowed);
        cb.Items.Clear();
        cb.Items.AddRange(opts);

        if (allowed.Length == 0)
        {
            cb.SelectedIndex = -1;
            cb.Enabled = false;
            return;
        }

        cb.Enabled = true;
        string pick = Array.IndexOf(allowed, cur) >= 0 ? cur
            : Array.IndexOf(allowed, preferred) >= 0 ? preferred
            : allowed[0];
        SetComboByValue(cb, pick);
    }

    private void LoadInnList()
    {
        string path = Path.Combine(AppContext.BaseDirectory, "INN.txt");
        if (!File.Exists(path)) return;
        foreach (var line in ReadLinesShared(path))
        {
            var parts = line.Split(';', 2);
            if (parts.Length == 2 && parts[0].Trim().Length > 0)
                _innList.Add((parts[0].Trim(), parts[1].Trim()));
        }
    }

    /// <summary>
    /// Reads lines with shared access - the file may be open in an editor (Excel/Notepad).
    /// </summary>
    private static List<string> ReadLinesShared(string path)
    {
        try
        {
            using var fs = new FileStream(path, FileMode.Open, FileAccess.Read, FileShare.ReadWrite | FileShare.Delete);
            using var sr = new StreamReader(fs, Encoding.UTF8);
            return sr.ReadToEnd().Split('\n').Select(l => l.TrimEnd('\r')).ToList();
        }
        catch
        {
            return new List<string>();
        }
    }

    private void OpenInnFile()
    {
        string path = Path.Combine(AppContext.BaseDirectory, "INN.txt");
        if (!File.Exists(path)) File.WriteAllText(path, "\u0418\u041d\u041d;\u041f\u043e\u0441\u0442\u0430\u0432\u0449\u0438\u043a" + Environment.NewLine, Encoding.UTF8);
        try { Process.Start(new ProcessStartInfo(path) { UseShellExecute = true }); } catch { }
    }

    private void OpenTemplateIdsFile()
    {
        string path = Path.Combine(AppContext.BaseDirectory, "template_ids.csv");
        if (!File.Exists(path))
        {
            MessageBox.Show("\u0424\u0430\u0439\u043b template_ids.csv \u043d\u0435 \u043d\u0430\u0439\u0434\u0435\u043d.", "Pdf2Csv", MessageBoxButtons.OK, MessageBoxIcon.Warning);
            return;
        }
        _templateIdsEdited = true;
        try { Process.Start(new ProcessStartInfo(path) { UseShellExecute = true }); } catch { }
    }

    private void UpdateTemplateHint()
    {
        string pg = FieldText("productGroup");
        _templateIdHint.Text = GroupSpecs.TryGetValue(pg, out var s)
            ? $"templateId ({string.Join(", ", s.TemplateIds)}):"
            : "templateId:";
    }

    private void OnGenerateXmlClick(object? sender, EventArgs e)
    {
        var fields = new Dictionary<string, string>();
        foreach (var (key, _, _, _) in XmlFields)
            fields[key] = FieldText(key);

        int tIdx = _templateIdCombo.SelectedIndex;
        string templateId = tIdx >= 0 && tIdx < _templateList.Count ? _templateList[tIdx].Id : "";
        fields["templateId"] = templateId;

        string group = fields["productGroup"];
        Log("\u2014\u2014 \u0424\u043e\u0440\u043c\u0438\u0440\u043e\u0432\u0430\u043d\u0438\u0435 XML \u2014\u2014");
        Log($"\u0413\u0440\u0443\u043f\u043f\u0430: {group}, templateId: {templateId}");

        if (!GroupSpecs.TryGetValue(group, out var spec))
        {
            _statusLabel.Text = $"\u041d\u0435\u0438\u0437\u0432\u0435\u0441\u0442\u043d\u0430\u044f \u0433\u0440\u0443\u043f\u043f\u0430 productGroup \u00ab{group}\u00bb";
            _statusLabel.ForeColor = Color.Red;
            Log($"\u041f\u0440\u0435\u0440\u0432\u0430\u043d\u043e: \u043d\u0435\u0438\u0437\u0432\u0435\u0441\u0442\u043d\u0430\u044f \u0433\u0440\u0443\u043f\u043f\u0430 productGroup \u00ab{group}\u00bb");
            return;
        }

        if (templateId.Length == 0)
        {
            _statusLabel.Text = "\u0412\u044b\u0431\u0435\u0440\u0438\u0442\u0435 templateId \u0438\u0437 \u0441\u043f\u0438\u0441\u043a\u0430";
            _statusLabel.ForeColor = Color.Red;
            Log("\u041f\u0440\u0435\u0440\u0432\u0430\u043d\u043e: \u043d\u0435 \u0432\u044b\u0431\u0440\u0430\u043d templateId");
            return;
        }

        if (Array.IndexOf(spec.TemplateIds, templateId) < 0)
        {
            _statusLabel.Text = $"templateId \u0434\u043b\u044f {group}: {string.Join(", ", spec.TemplateIds)}";
            _statusLabel.ForeColor = Color.Red;
            Log($"\u041f\u0440\u0435\u0440\u0432\u0430\u043d\u043e: templateId {templateId} \u043d\u0435\u0434\u043e\u043f\u0443\u0441\u0442\u0438\u043c \u0434\u043b\u044f \u0433\u0440\u0443\u043f\u043f\u044b {group} (\u043e\u0436\u0438\u0434\u0430\u0435\u0442\u0441\u044f: {string.Join(", ", spec.TemplateIds)})");
            return;
        }

        var products = new List<(string Gtin, string Qty, int Line, string Meta)>();
        var errors = new List<string>();
        string[] lines = _inputBox.Text.Replace("\r\n", "\n").Replace('\r', '\n').Split('\n');
        int inputRows = 0;

        for (int i = 0; i < lines.Length; i++)
        {
            string line = lines[i].Trim();
            if (line.Length == 0)
                continue;
            inputRows++;

            string[] parts = line.Split(new[] { ';', '\t' }, StringSplitOptions.TrimEntries);
            string meta = "", gtin = "", qtyRaw = "";
            if (parts.Length >= 3 && parts[0].Length > 0 && parts[1].Length > 0 && parts[2].Length > 0)
            {
                meta = parts[0];
                gtin = parts[1];
                qtyRaw = parts[2];
            }
            else if (parts.Length == 2 && parts[0].Length > 0 && parts[1].Length > 0)
            {
                gtin = parts[0];
                qtyRaw = parts[1];
            }
            else
            {
                errors.Add($"\u0441\u0442\u0440\u043e\u043a\u0430 {i + 1}: \u043e\u0436\u0438\u0434\u0430\u0435\u0442\u0441\u044f [\u043c\u0435\u0442\u043a\u0430;]GTIN;\u043a\u043e\u043b\u0438\u0447\u0435\u0441\u0442\u0432\u043e (\u0440\u0430\u0437\u0434\u0435\u043b\u0438\u0442\u0435\u043b\u044c ; \u0438\u043b\u0438 Tab)");
                continue;
            }

            if (_zeroGtinBox.Checked && gtin.Length > 0 && !gtin.StartsWith('0'))
                gtin = "0" + gtin;

            if (!Regex.IsMatch(gtin, @"^[0-9]{14}$"))
            {
                errors.Add($"\u0441\u0442\u0440\u043e\u043a\u0430 {i + 1}: GTIN \u0434\u043e\u043b\u0436\u0435\u043d \u0441\u043e\u0434\u0435\u0440\u0436\u0430\u0442\u044c 14 \u0446\u0438\u0444\u0440, \u043f\u043e\u043b\u0443\u0447\u0435\u043d\u043e \u00ab{gtin}\u00bb");
                continue;
            }

            if (!int.TryParse(qtyRaw, out int qty) || qty < 1 || qty > 150000)
            {
                errors.Add($"\u0441\u0442\u0440\u043e\u043a\u0430 {i + 1}: \u043a\u043e\u043b\u0438\u0447\u0435\u0441\u0442\u0432\u043e 1\u2026150000, \u043f\u043e\u043b\u0443\u0447\u0435\u043d\u043e \u00ab{qtyRaw}\u00bb");
                continue;
            }

            products.Add((gtin, qty.ToString(), i + 1, meta));
        }

        Log($"\u0421\u0442\u0440\u043e\u043a \u0432\u0432\u043e\u0434\u0430: {inputRows}, \u043f\u043e\u0437\u0438\u0446\u0438\u0439 \u0440\u0430\u0441\u043f\u043e\u0437\u043d\u0430\u043d\u043e: {products.Count}");

        if (products.Count == 0)
        {
            _statusLabel.Text = "\u041d\u0435\u0442 \u0434\u0430\u043d\u043d\u044b\u0445 \u0434\u043b\u044f XML";
            _statusLabel.ForeColor = Color.Red;
            Log("\u041f\u0440\u0435\u0440\u0432\u0430\u043d\u043e: \u043d\u0435\u0442 \u0434\u0430\u043d\u043d\u044b\u0445 \u0434\u043b\u044f XML");
            LogErrors("\u041e\u0448\u0438\u0431\u043a\u0438 \u0432\u0432\u043e\u0434\u0430", errors);
            return;
        }

        if (products.Count > 10)
        {
            string ignoredRows = string.Join(", ", products.Skip(10).Select(p => p.Line));
            Log($"\u0412\u043d\u0438\u043c\u0430\u043d\u0438\u0435: \u043e\u0431\u0440\u0430\u0431\u0430\u0442\u044b\u0432\u0430\u0435\u0442\u0441\u044f \u043d\u0435 \u0431\u043e\u043b\u0435\u0435 10 \u043f\u043e\u0437\u0438\u0446\u0438\u0439 \u2014 \u043f\u0440\u043e\u0438\u0433\u043d\u043e\u0440\u0438\u0440\u043e\u0432\u0430\u043d\u044b \u0441\u0442\u0440\u043e\u043a\u0438: {ignoredRows} (\u0432 \u0437\u0430\u043a\u0430\u0437 \u0432\u043e\u0439\u0434\u0443\u0442 \u043f\u0435\u0440\u0432\u044b\u0435 10)");
            products = products.Take(10).ToList();
        }

        var orderIdParts = products.Where(p => p.Meta.Length > 0).Select(p => p.Meta).ToList();
        if (orderIdParts.Count > 0)
        {
            string oidJoined = string.Join(",", orderIdParts);
            if (oidJoined.Length > 256)
            {
                _statusLabel.Text = "productionOrderId \u0434\u043b\u0438\u043d\u043d\u0435\u0435 256 \u0441\u0438\u043c\u0432\u043e\u043b\u043e\u0432";
                _statusLabel.ForeColor = Color.Red;
                Log("\u041f\u0440\u0435\u0440\u0432\u0430\u043d\u043e: productionOrderId \u0434\u043b\u0438\u043d\u043d\u0435\u0435 256 \u0441\u0438\u043c\u0432\u043e\u043b\u043e\u0432");
                return;
            }
            fields["productionOrderId"] = oidJoined;
            Log($"productionOrderId: {oidJoined}");
        }

        Log($"\u043f\u043e\u0437\u0438\u0446\u0438\u0439 \u043a \u043e\u0431\u0440\u0430\u0431\u043e\u0442\u043a\u0435: {products.Count}");

        string xml = BuildXml(products, fields);
        var (schemaErrors, schemaLoaded) = ValidateXml(xml);

        if (!schemaLoaded)
        {
            Log("XSD: \u0444\u0430\u0439\u043b \u0441\u0445\u0435\u043c\u044b \u043d\u0435 \u043d\u0430\u0439\u0434\u0435\u043d \u0440\u044f\u0434\u043e\u043c \u0441 \u043f\u0440\u043e\u0433\u0440\u0430\u043c\u043c\u043e\u0439 \u2014 \u043f\u0440\u043e\u0432\u0435\u0440\u043a\u0430 \u043d\u0435 \u0432\u044b\u043f\u043e\u043b\u043d\u0435\u043d\u0430");
        }
        else if (schemaErrors.Count == 0)
        {
            Log("XSD: \u043f\u0440\u043e\u0432\u0435\u0440\u043a\u0430 \u043f\u0440\u043e\u0439\u0434\u0435\u043d\u0430");
        }

        LogErrors("\u041e\u0448\u0438\u0431\u043a\u0438 \u0432\u0432\u043e\u0434\u0430", errors);
        LogErrors($"\u041e\u0448\u0438\u0431\u043a\u0438 \u0441\u0445\u0435\u043c\u044b XSD ({group})", schemaErrors);

        string oid = fields["productionOrderId"];
        string baseName = oid.Length == 0
            ? "order"
            : string.Join("_", oid.Split(Path.GetInvalidFileNameChars(), StringSplitOptions.None));

        // Add "order_" prefix
        string fileName = $"order_{baseName}.xml";

        using var frm = new XmlPreviewForm(xml, products.Count, fileName);
        frm.ShowDialog(this);

        // Use the real path chosen in the Save dialog (if any) so clipboard copy works.
        ShowSavedStatus(frm.SavedFilePath.Length > 0
            ? frm.SavedFilePath
            : Path.Combine(AppContext.BaseDirectory, fileName));

        Log($"\u0418\u0442\u043e\u0433: XML \u0441\u0444\u043e\u0440\u043c\u0438\u0440\u043e\u0432\u0430\u043d, \u043f\u043e\u0437\u0438\u0446\u0438\u0439 {products.Count}, \u043e\u0448\u0438\u0431\u043e\u043a XSD: {schemaErrors.Count}, \u043e\u0448\u0438\u0431\u043e\u043a \u0432\u0432\u043e\u0434\u0430: {errors.Count}");
        Log(new string('-', 40));

        if (schemaErrors.Count > 0)
        {
            _statusLabel.Text = $"XML \u0441 \u043e\u0448\u0438\u0431\u043a\u0430\u043c\u0438 XSD: {schemaErrors.Count}, \u043f\u043e\u0437\u0438\u0446\u0438\u0439 {products.Count}";
            _statusLabel.ForeColor = Color.Red;
        }
        else if (errors.Count > 0)
        {
            _statusLabel.Text = $"XML \u0433\u043e\u0442\u043e\u0432: \u043f\u043e\u0437\u0438\u0446\u0438\u0439 {products.Count}, \u043f\u0440\u043e\u043f\u0443\u0449\u0435\u043d\u043e \u0441\u0442\u0440\u043e\u043a: {errors.Count}";
            _statusLabel.ForeColor = Color.Yellow;
        }
        else
        {
            _statusLabel.Text = $"XML \u0433\u043e\u0442\u043e\u0432: \u043f\u043e\u0437\u0438\u0446\u0438\u0439 {products.Count} (\u0441\u0445\u0435\u043c\u0430 XSD \u043e\u041a)";
            _statusLabel.ForeColor = Color.LightGreen;
        }
    }

    private static (List<string> Errors, bool Loaded) ValidateXml(string xml)
    {
        var errs = new List<string>();
        string xsdPath = Path.Combine(AppContext.BaseDirectory, "oms_order.xsd");
        if (!File.Exists(xsdPath))
            return (errs, false);

        try
        {
            var schemas = new XmlSchemaSet();
            using (var r = XmlReader.Create(xsdPath))
                schemas.Add("urn:oms.order", r);

            var doc = XDocument.Parse(xml, LoadOptions.SetLineInfo);
            doc.Validate(schemas, (_, ev) => errs.Add(ev.Message));
        }
        catch (Exception ex)
        {
            errs.Add("XSD: " + ex.Message);
        }

        return (errs, true);
    }

    private void LogErrors(string title, List<string> errors)
    {
        if (errors.Count == 0)
            return;

        _logBox.AppendText($"\r\n{title} ({errors.Count}):\r\n");
        foreach (var err in errors)
            _logBox.AppendText($"  {err}\r\n");
        _logBox.AppendText(new string('-', 40) + "\r\n");
    }

    private void Log(string msg) => _logBox.AppendText(msg + "\r\n");

    /// <summary>
    /// Shows the clickable green bottom label for a saved file (CSV or XML).
    /// Clicking it copies the full path to the clipboard.
    /// </summary>
    private void ShowSavedStatus(string filePath)
    {
        _savedFilePath = Path.GetFullPath(filePath);
        _saveStatusLabel.Text = $"\u0421\u043e\u0445\u0440\u0430\u043d\u0435\u043d\u043e: {Path.GetFileName(_savedFilePath)}";
        _saveStatusLabel.Show();
    }

    private sealed record Opt(string Value, string Desc)
    {
        public override string ToString() => Desc.Length == 0 ? Value : $"{Value} \u2014 {Desc}";
    }

    /// <summary>
    /// ComboBox that triggers OnCtrlClick on Ctrl + Left Mouse click
    /// (instead of opening the dropdown list).
    /// </summary>
    private sealed class CtrlEditComboBox : ComboBox
    {
        private const int WM_LBUTTONDOWN = 0x0201;

        public Action? OnCtrlClick { get; set; }

        public CtrlEditComboBox()
        {
            // For DropDownStyle.DropDown the click goes to the internal Edit control,
            // so MouseDown (bubbled) is the only way to catch it.
            MouseDown += (_, e) =>
            {
                if (e.Button == MouseButtons.Left && (ModifierKeys & Keys.Control) == Keys.Control)
                    OnCtrlClick?.Invoke();
            };
        }

        protected override void WndProc(ref Message m)
        {
            // For DropDownStyle.DropDownList the click goes to the ComboBox itself.
            // Swallow the message so the dropdown list does not open.
            if (m.Msg == WM_LBUTTONDOWN && (ModifierKeys & Keys.Control) == Keys.Control)
            {
                OnCtrlClick?.Invoke();
                return;
            }
            base.WndProc(ref m);
        }
    }

    private static readonly Dictionary<string, string> OptDesc = new()
    {
        ["lp"] = "\u041e\u0434\u0435\u0436\u0434\u0430 \u0438 \u0431\u0435\u043b\u044c\u0451",
        ["shoes"] = "\u041e\u0431\u0443\u0432\u044c",
        ["tobacco"] = "\u0422\u0430\u0431\u0430\u0447\u043d\u0430\u044f \u043f\u0440\u043e\u0434\u0443\u043a\u0446\u0438\u044f",
        ["perfumery"] = "\u0414\u0443\u0445\u0438 \u0438 \u0442\u0443\u0430\u043b\u0435\u0442\u043d\u0430\u044f \u0432\u043e\u0434\u0430",
        ["tires"] = "\u0428\u0438\u043d\u044b \u0438 \u043f\u043e\u043a\u0440\u044b\u0448\u043a\u0438",
        ["electronics"] = "\u0424\u043e\u0442\u043e\u043a\u0430\u043c\u0435\u0440\u044b \u0438 \u0444\u043e\u0442\u043e\u0432\u0441\u043f\u044b\u0448\u043a\u0438",
        ["pharma"] = "\u041b\u0435\u043a\u0430\u0440\u0441\u0442\u0432\u0435\u043d\u043d\u044b\u0435 \u0441\u0440\u0435\u0434\u0441\u0442\u0432\u0430",
        ["milk"] = "\u041c\u043e\u043b\u043e\u0447\u043d\u0430\u044f \u043f\u0440\u043e\u0434\u0443\u043a\u0446\u0438\u044f",
        ["bicycle"] = "\u0412\u0435\u043b\u043e\u0441\u0438\u043f\u0435\u0434\u044b \u0438 \u0432\u0435\u043b\u043e\u0441\u0438\u043f\u0435\u0434\u043d\u044b\u0435 \u0440\u0430\u043c\u044b",
        ["wheelchairs"] = "\u041c\u0435\u0434\u0438\u0446\u0438\u043d\u0441\u043a\u0438\u0435 \u043a\u043e\u043b\u044f\u0441\u043a\u0438",
        ["otp"] = "\u0410\u043b\u044c\u0442\u0435\u0440\u043d\u0430\u0442\u0438\u0432\u043d\u0430\u044f \u0442\u0430\u0431\u0430\u0447\u043d\u0430\u044f \u043f\u0440\u043e\u0434\u0443\u043a\u0446\u0438\u044f",
        ["water"] = "\u041f\u0438\u0442\u044c\u0435\u0432\u0430\u044f \u0432\u043e\u0434\u0430",
        ["beer"] = "\u041f\u0438\u0432\u043e, \u0441\u0438\u0434\u0440, \u043f\u0438\u0432\u043e\u0432\u0430\u0440\u0435\u043d\u043d\u044b\u0435 \u043d\u0430\u043f\u0438\u0442\u043a\u0438",
        ["ncp"] = "\u041d\u0438\u043a\u043e\u0442\u0438\u043d\u043e\u0441\u043e\u0434\u0435\u0440\u0436\u0430\u0449\u0430\u044f \u043f\u0440\u043e\u0434\u0443\u043a\u0446\u0438\u044f",
        ["bio"] = "\u0411\u0410\u0414 \u0438 \u043b\u0435\u043a\u0430\u0440\u0441\u0442\u0432\u0435\u043d\u043d\u044b\u0435 \u0441\u0440\u0435\u0434\u0441\u0442\u0432\u0430",
        ["antiseptic"] = "\u0410\u043d\u0442\u0438\u0441\u0435\u043f\u0442\u0438\u043a\u0438 \u0438 \u0434\u0435\u0437\u0438\u043d\u0444\u0438\u0446\u0438\u0440\u0443\u044e\u0449\u0438\u0435 \u0441\u0440\u0435\u0434\u0441\u0442\u0432\u0430",
        ["petfood"] = "\u041a\u043e\u0440\u043c\u0430 \u0434\u043b\u044f \u0436\u0438\u0432\u043e\u0442\u043d\u044b\u0445",
        ["seafood"] = "\u041c\u043e\u0440\u0435\u043f\u0440\u043e\u0434\u0443\u043a\u0442\u044b",
        ["nabeer"] = "\u0411\u0435\u0437\u0430\u043b\u043a\u043e\u0433\u043e\u043b\u044c\u043d\u043e\u0435 \u043f\u0438\u0432\u043e",
        ["softdrinks"] = "\u0421\u043e\u043a\u0438 \u0438 \u0431\u0435\u0437\u0430\u043b\u043a\u043e\u0433\u043e\u043b\u044c\u043d\u044b\u0435 \u043d\u0430\u043f\u0438\u0442\u043a\u0438",
        ["toys"] = "\u0418\u0433\u0440\u044b \u0438 \u0438\u0433\u0440\u0443\u0448\u043a\u0438 \u0434\u043b\u044f \u0434\u0435\u0442\u0435\u0439",
        ["titan"] = "\u0422\u0438\u0442\u0430\u043d \u0438 \u0442\u0438\u0442\u0430\u043d\u0441\u043e\u0434\u0435\u0440\u0436\u0430\u0449\u0430\u044f \u043f\u0440\u043e\u0434\u0443\u043a\u0446\u0438\u044f",
        ["radio"] = "\u0420\u0430\u0434\u0438\u043e\u044d\u043b\u0435\u043a\u0442\u0440\u043e\u043d\u043d\u0430\u044f \u043f\u0440\u043e\u0434\u0443\u043a\u0446\u0438\u044f",
        ["vegetableoil"] = "\u0420\u0430\u0441\u0442\u0438\u0442\u0435\u043b\u044c\u043d\u044b\u0435 \u043c\u0430\u0441\u043b\u0430",
        ["chemistry"] = "\u041a\u043e\u0441\u043c\u0435\u0442\u0438\u043a\u0430 \u0438 \u0431\u044b\u0442\u043e\u0432\u0430\u044f \u0445\u0438\u043c\u0438\u044f",
        ["opticfiber"] = "\u041e\u043f\u0442\u043e\u0432\u043e\u043b\u043e\u043a\u043d\u043e \u0438 \u043e\u043f\u0442\u043e\u0432\u043e\u043b\u043e\u043a\u043e\u043d\u043d\u0430\u044f \u043f\u0440\u043e\u0434\u0443\u043a\u0446\u0438\u044f",
        ["conserve"] = "\u041a\u043e\u043d\u0441\u0435\u0440\u0432\u0438\u0440\u043e\u0432\u0430\u043d\u043d\u0430\u044f \u043f\u0440\u043e\u0434\u0443\u043a\u0446\u0438\u044f",
        ["vetpharma"] = "\u0412\u0435\u0442\u0435\u0440\u0438\u043d\u0430\u0440\u043d\u044b\u0435 \u043f\u0440\u0435\u043f\u0430\u0440\u0430\u0442\u044b",
        ["grocery"] = "\u0411\u0430\u043a\u0430\u043b\u0435\u0439\u043d\u0430\u044f \u043f\u0440\u043e\u0434\u0443\u043a\u0446\u0438\u044f",
        ["1"] = "\u041e\u043f\u043b\u0430\u0442\u0430 \u043f\u043e \u044d\u043c\u0438\u0441\u0441\u0438\u0438",
        ["2"] = "\u041e\u043f\u043b\u0430\u0442\u0430 \u043f\u043e \u043d\u0430\u043d\u0435\u0441\u0435\u043d\u0438\u044e",
        ["PRODUCTION"] = "\u041f\u0440\u043e\u0438\u0437\u0432\u043e\u0434\u0441\u0442\u0432\u043e",
        ["IMPORT"] = "\u0418\u043c\u043f\u043e\u0440\u0442",
        ["REMAINS"] = "\u041e\u0441\u0442\u0430\u0442\u043a\u0438",
        ["CROSSBORDER"] = "\u0422\u0440\u0430\u043d\u0441\u0433\u0440\u0430\u043d\u0438\u0447\u043d\u0430\u044f \u043f\u0435\u0440\u0435\u0432\u043e\u0437\u043a\u0430",
        ["REMARK"] = "\u041f\u0435\u0440\u0435\u043c\u0430\u0440\u043a\u0438\u0440\u043e\u0432\u043a\u0430",
        ["COMMISSION"] = "\u041a\u043e\u043c\u0438\u0441\u0441\u0438\u044f",
        ["REAPPLY"] = "\u041c\u0430\u0440\u043a\u0438\u0440\u043e\u0432\u043a\u0430 \u0432\u043d\u0435 \u043f\u0440\u043e\u0438\u0437\u0432\u043e\u0434\u0441\u0442\u0432\u0430 \u0438\u043b\u0438 \u0438\u043c\u043f\u043e\u0440\u0442\u0430",
        ["SELF_MADE"] = "\u0421\u0430\u043c\u043e\u0441\u0442\u043e\u044f\u0442\u0435\u043b\u044c\u043d\u043e",
        ["CEM"] = "\u0426\u042d\u041c",
        ["CM"] = "\u041a\u043e\u043d\u0442\u0440\u0430\u043a\u0442\u043d\u043e\u0435 \u043f\u0440\u043e\u0438\u0437\u0432\u043e\u0434\u0441\u0442\u0432\u043e",
        ["CL"] = "\u041b\u043e\u0433\u0438\u0441\u0442\u0438\u0447\u0435\u0441\u043a\u0438\u0439 \u0441\u043a\u043b\u0430\u0434",
        ["CA"] = "\u041a\u043e\u043c\u0438\u0441\u0441\u0438\u043e\u043d\u043d\u043e\u0435 \u0430\u0433\u0435\u043d\u0442\u0438\u0440\u043e\u0432\u0430\u043d\u0438\u0435",
        ["OPERATOR"] = "\u041e\u043f\u0435\u0440\u0430\u0442\u043e\u0440\u043e\u043c",
        ["UNIT"] = "\u0415\u0434\u0438\u043d\u0438\u0446\u0430",
        ["BUNDLE"] = "\u041f\u0430\u0447\u043a\u0430",
        ["SET"] = "\u041d\u0430\u0431\u043e\u0440",
        ["GROUP"] = "\u0413\u0440\u0443\u043f\u043f\u0430"
    };

    private static Opt[] ToOpts(string[] values)
    {
        var arr = new Opt[values.Length];
        for (int i = 0; i < values.Length; i++)
            arr[i] = new Opt(values[i], OptDesc.TryGetValue(values[i], out var d) ? d : "");
        return arr;
    }

    private static void SetComboByValue(ComboBox cb, string value)
    {
        foreach (object item in cb.Items)
        {
            if (item is Opt o && o.Value == value)
            {
                cb.SelectedItem = item;
                return;
            }
        }
    }

    private void SetComboValue(string key, string value)
    {
        if (_fieldControls.TryGetValue(key, out var c) && c is ComboBox cb)
            SetComboByValue(cb, value);
    }

    private static string BuildXml(List<(string Gtin, string Qty, int Line, string Meta)> products, IReadOnlyDictionary<string, string> f)
    {
        string V(string key) => f.TryGetValue(key, out var v) ? v.Trim() : "";
        static string Esc(string s) => s.Replace("&", "&amp;").Replace("<", "&lt;").Replace(">", "&gt;");

        string groupValue = V("productGroup");
        GroupSpecs.TryGetValue(groupValue, out var spec);
        string groupTag = Regex.Replace(groupValue, @"[^A-Za-z0-9_.\-]", "_");
        if (groupTag.Length == 0 || !(char.IsLetter(groupTag[0]) || groupTag[0] == '_'))
            groupTag = "radio";

        const string nl = "\n";
        const string i1 = "   ";
        const string i2 = "      ";
        const string i3 = "         ";
        const string i4 = "            ";
        const string i5 = "               ";

        var sb = new StringBuilder();

        void Opt(string indent, string tag, string value)
        {
            if (value.Length == 0)
                return;
            sb.Append(indent).Append('<').Append(tag).Append('>')
              .Append(Esc(value)).Append("</").Append(tag).Append('>').Append(nl);
        }

        sb.Append("<?xml version=\"1.0\" encoding=\"utf-8\"?>").Append(nl);
        sb.Append("<order xmlns=\"urn:oms.order\" xsi:schemaLocation=\"urn:oms.order schema.xsd\" xmlns:xsi=\"http://www.w3.org/2001/XMLSchema-instance\">").Append(nl);
        sb.Append(i1).Append('<').Append(groupTag).Append('>').Append(nl);
        sb.Append(i2).Append("<productGroup>").Append(Esc(groupValue)).Append("</productGroup>").Append(nl);
        Opt(i2, "contactPerson", V("contactPerson"));
        Opt(i2, "paymentType", V("paymentType"));
        Opt(i2, "releaseMethodType", V("releaseMethodType"));
        Opt(i2, "createMethodType", V("createMethodType"));
        Opt(i2, "productionOrderId", V("productionOrderId"));
        sb.Append(i2).Append("<products>").Append(nl);

        foreach (var p in products)
        {
            sb.Append(i3).Append("<product>").Append(nl);
            sb.Append(i4).Append("<gtin>").Append(Esc(p.Gtin)).Append("</gtin>").Append(nl);
            sb.Append(i4).Append("<quantity>").Append(Esc(p.Qty)).Append("</quantity>").Append(nl);
            sb.Append(i4).Append("<serialNumberType>").Append(Esc(V("serialNumberType"))).Append("</serialNumberType>").Append(nl);

            string serialNumber = V("serialNumber");
            if (V("serialNumberType") == "SELF_MADE" && serialNumber.Length > 0)
            {
                sb.Append(i4).Append("<serialNumbers>").Append(nl);
                sb.Append(i5).Append("<serialNumber>").Append(Esc(serialNumber)).Append("</serialNumber>").Append(nl);
                sb.Append(i4).Append("</serialNumbers>").Append(nl);
            }

            if (spec is { Cis.Length: > 0 })
            {
                string cis = V("cisType").Length > 0 ? V("cisType") : spec.Cis[0];
                sb.Append(i4).Append("<cisType>").Append(Esc(cis)).Append("</cisType>").Append(nl);
            }

            sb.Append(i4).Append("<templateId>").Append(Esc(V("templateId"))).Append("</templateId>").Append(nl);

            if (spec is { HasProducer: true })
                Opt(i4, "producer", V("producer"));

            sb.Append(i3).Append("</product>").Append(nl);
        }

        sb.Append(i2).Append("</products>").Append(nl);
        sb.Append(i1).Append("</").Append(groupTag).Append('>').Append(nl);
        sb.Append("</order>").Append(nl);
        return sb.ToString();
    }

    private async Task ProcessFile(string pdfPath)
    {
        if (!File.Exists(pdfPath))
        {
            _statusLabel.Text = "\u0424\u0430\u0439\u043b \u043d\u0435 \u043d\u0430\u0439\u0434\u0435\u043d";
            _statusLabel.ForeColor = Color.Red;
            _openCsvBtn.Visible = false;
            return;
        }

        _openBtn.Enabled = false;
        _openCsvBtn.Visible = false;
        _saveStatusLabel.Hide();
        _statusLabel.Text = "\u041e\u0431\u0440\u0430\u0431\u043e\u0442\u043a\u0430...";
        _statusLabel.ForeColor = Color.Orange;
        _logBox.Clear();
        _logBox.AppendText($"PDF: {Path.GetFileName(pdfPath)}\r\n");
        Application.DoEvents();

        var sw = Stopwatch.StartNew();
        Decoder.DecodeResult res;
        try
        {
            res = Decoder.DecodeFile(pdfPath);
        }
        catch (Exception ex)
        {
            _statusLabel.Text = "\u041e\u0448\u0438\u0431\u043a\u0430";
            _statusLabel.ForeColor = Color.Red;
            _logBox.AppendText($"\r\nERROR: {ex.Message}\r\n");
            _openBtn.Enabled = true;
            _openCsvBtn.Visible = false;
            return;
        }
        sw.Stop();

        string csvPath = Path.ChangeExtension(pdfPath, ".csv");
        try
        {
            await ProcessDecodedValuesAsync(res, csvPath, Path.GetFileName(pdfPath));
        }
        catch (Exception ex)
        {
            _statusLabel.Text = "\u041e\u0448\u0438\u0431\u043a\u0430 \u0437\u0430\u043f\u0438\u0441\u0438";
            _statusLabel.ForeColor = Color.Red;
            _logBox.AppendText($"\r\nSAVE ERROR: {ex.Message}\r\n");
            _openBtn.Enabled = true;
            _openCsvBtn.Visible = false;
            return;
        }

        _lastCsvPath = csvPath;
        ShowSavedStatus(csvPath);

        _statusLabel.Text = $"\u0421\u0442\u0440\u043e\u043a: {res.Pages} \u0438\u0437 \u043e\u0431\u043d\u0430\u0440\u0443\u0436\u0435\u043d\u043e {res.Decoded}, \u043e\u0448\u0438\u0431\u043e\u043a: {res.Failed}";
        _statusLabel.ForeColor = res.Failed == 0 ? Color.LightGreen : Color.Yellow;

        _logBox.AppendText($"\r\n\u0421\u0442\u0440\u043e\u043a \u043e\u0431\u043d\u0430\u0440\u0443\u0436\u0435\u043d\u043e: {res.Pages}\r\n");
        _logBox.AppendText($"\u0423\u0441\u043f\u0435\u0448\u043d\u043e \u0434\u0435\u043a\u043e\u0434: {res.Decoded}\r\n");
        _logBox.AppendText($"\u0424\u0430\u0439\u043b \u0441\u043e\u0445\u0440\u0430\u043d\u0451\u043d: {Path.GetFileName(csvPath)}\r\n");
        _logBox.AppendText($"\u0412\u0440\u0435\u043c\u044f: {sw.ElapsedMilliseconds} \u043c\u0441\r\n");
        _logBox.AppendText(new string('-', 40) + "\r\n");

        int showCount = Math.Min(10, res.Values.Length);
        for (int i = 0; i < showCount; i++)
        {
            _logBox.AppendText($"[{i + 1}] {res.Values[i]}\r\n");
        }
        if (res.Values.Length > showCount)
            _logBox.AppendText($"... (\u0435\u0449\u0451 {res.Values.Length - showCount})\r\n");

        _openBtn.Enabled = true;
        _openCsvBtn.Visible = true;
    }

    private async Task ProcessFiles(string[] pdfPaths)
    {
        var allValues = new List<string>();
        int totalPages = 0, totalDecoded = 0, totalFailed = 0;
        var sw = Stopwatch.StartNew();

        _openBtn.Enabled = false;
        _openCsvBtn.Visible = false;
        _saveStatusLabel.Hide();
        _statusLabel.Text = "\u041e\u0431\u0440\u0430\u0431\u043e\u0442\u043a\u0430...";
        _statusLabel.ForeColor = Color.Orange;
        _logBox.Clear();
        _logBox.AppendText($"PDF файлов: {pdfPaths.Length}\r\n");
        Application.DoEvents();

        foreach (var pdfPath in pdfPaths)
        {
            if (!File.Exists(pdfPath))
            {
                _logBox.AppendText($"Файл не найден: {Path.GetFileName(pdfPath)}\r\n");
                continue;
            }

            _logBox.AppendText($"Обработка: {Path.GetFileName(pdfPath)}\r\n");
            Application.DoEvents();

            Decoder.DecodeResult res;
            try
            {
                res = Decoder.DecodeFile(pdfPath);
            }
            catch (Exception ex)
            {
                _logBox.AppendText($"\r\nERROR ({Path.GetFileName(pdfPath)}): {ex.Message}\r\n");
                continue;
            }

            totalPages += res.Pages;
            totalDecoded += res.Decoded;
            totalFailed += res.Failed;

            // Process each file with NC check if enabled
            string tempCsvName = $"temp_{DateTime.Now:yyyyMMdd_HHmmss}_{Guid.NewGuid():N}.csv";
            string tempCsvPath = Path.Combine(Path.GetDirectoryName(pdfPath) ?? "", tempCsvName);
            await ProcessDecodedValuesAsync(res, tempCsvPath, Path.GetFileName(pdfPath));

            // Read back the processed values
            if (File.Exists(tempCsvPath))
            {
                var lines = File.ReadAllLines(tempCsvPath, new UTF8Encoding(false));
                allValues.AddRange(lines);
                File.Delete(tempCsvPath);
            }
            else
            {
                allValues.AddRange(res.Values);
            }

            _logBox.AppendText($"  Страниц: {res.Pages}, декодировано: {res.Decoded}, ошибок: {res.Failed}\r\n");
        }

        sw.Stop();

        string csvName = $"combined_{DateTime.Now:yyyyMMdd_HHmmss}.csv";
        string csvPath = Path.Combine(Path.GetDirectoryName(pdfPaths[0]) ?? "", csvName);

        try
        {
            File.WriteAllText(csvPath, string.Join("\n", allValues), new UTF8Encoding(false));
        }
        catch (Exception ex)
        {
            _statusLabel.Text = "\u041e\u0448\u0438\u0431\u043a\u0430 \u0437\u0430\u043f\u0438\u0441\u0438";
            _statusLabel.ForeColor = Color.Red;
            _logBox.AppendText($"\r\nSAVE ERROR: {ex.Message}\r\n");
            _openBtn.Enabled = true;
            _openCsvBtn.Visible = false;
            return;
        }

        _lastCsvPath = csvPath;
        ShowSavedStatus(csvPath);

        _statusLabel.Text = $"\u0424\u0430\u0439\u043b\u043e\u0432: {pdfPaths.Length}, строк: {totalPages}, декодировано: {totalDecoded}, ошибок: {totalFailed}";
        _statusLabel.ForeColor = totalFailed == 0 ? Color.LightGreen : Color.Yellow;

        _logBox.AppendText($"\r\nИтог: файлов={pdfPaths.Length}, строк={totalPages}, декодировано={totalDecoded}, ошибок={totalFailed}\r\n");
        _logBox.AppendText($"Файл сохранён: {csvName}\r\n");
        _logBox.AppendText($"Время: {sw.ElapsedMilliseconds} мс\r\n");
        _logBox.AppendText(new string('-', 40) + "\r\n");

        int showCount = Math.Min(10, allValues.Count);
        for (int i = 0; i < showCount; i++)
        {
            _logBox.AppendText($"[{i + 1}] {allValues[i]}\r\n");
        }
        if (allValues.Count > showCount)
            _logBox.AppendText($"... (ещё {allValues.Count - showCount})\r\n");

        _openBtn.Enabled = true;
        _openCsvBtn.Visible = true;
    }

    // National Catalog helper class
    private sealed class NationalCatalogClient
    {
        private readonly HttpClient _http;
        private readonly Action<string> _log;

        public NationalCatalogClient(HttpClient http, Action<string> log)
        {
            _http = http;
            _log = log;
        }

        private readonly Dictionary<string, string> _cache = new();

        public async Task<string?> GetMaxValueAsync(string gtin)
        {
            if (_cache.TryGetValue(gtin, out var cached))
                return cached;

            try
            {
                // Search for GTIN
                string searchUrl = $"https://xn----7sbabas4ajkhfocclk9d3cvfsa.xn--p1ai/search/?q={gtin}&type=goods";
                string searchHtml;
                try
                {
                    searchHtml = await _http.GetStringAsync(searchUrl);
                }
                catch (Exception ex)
                {
                    _log($"\u041e\u0448\u0438\u0431\u043a\u0430 \u043f\u043e\u0438\u0441\u043a\u0430 \u043d\u0430\u0446\u043a\u0430\u0442\u0430\u043b\u043e\u0433\u0430 \u0434\u043b\u044f GTIN {gtin}: {ex.Message}");
                    return null;
                }

                // Extract product links: <a href=".../product/..."> with class="link-gray"
                var productLinks = Regex.Matches(searchHtml, @"<a\s+href=""([^""]*/product/[^""]+)""\s+class=""link-gray""")
                    .Cast<Match>()
                    .Select(m => m.Groups[1].Value)
                    .ToList();

                if (productLinks.Count == 0)
                {
                    _log($"\u041d\u0430\u0446\u043a\u0430\u0442\u0430\u043b\u043e\u0433: GTIN {gtin} \u043d\u0435 \u043d\u0430\u0439\u0434\u0435\u043d");
                    _cache[gtin] = "";
                    return null;
                }

                // Prefer link starting with /product/{gtin} (without leading zeros)
                string productUrl = productLinks.FirstOrDefault(l => l.Contains($"/product/{gtin}"))
                                  ?? productLinks.First();
                productUrl = productUrl.StartsWith("http") ? productUrl : $"https://xn----7sbabas4ajkhfocclk9d3cvfsa.xn--p1ai{productUrl}";

                // Fetch product page
                string productHtml;
                try
                {
                    productHtml = await _http.GetStringAsync(productUrl);
                }
                catch (Exception ex)
                {
                    _log($"\u041e\u0448\u0438\u0431\u043a\u0430 \u0437\u0430\u0433\u0440\u0443\u0437\u043a\u0438 \u043a\u0430\u0440\u0442\u043e\u0447\u043a\u0438 {productUrl}: {ex.Message}");
                    _cache[gtin] = "";
                    return null;
                }

                // Parse table: <th>...</th>\s*<td>...</td>
                var rows = Regex.Matches(productHtml, @"<th[^>]*>(.*?)</th>\s*<td[^>]*>(.*?)</td>", RegexOptions.Singleline);
                foreach (Match row in rows.Cast<Match>())
                {
                    string th = Regex.Replace(row.Groups[1].Value, @"<[^>]+>", "").Trim();
                    string td = Regex.Replace(row.Groups[2].Value, @"<[^>]+>", "").Trim();

                    if (th.Contains("\u041c\u0430\u043a\u0441\u0438\u043c\u0430\u043b\u044c\u043d\u043e\u0435 \u0437\u043d\u0430\u0447\u0435\u043d\u0438\u0435") &&
                        th.Contains("\u043d\u043e\u043c\u0438\u043d\u0430\u043b\u044c\u043d\u043e\u0435 \u0437\u043d\u0430\u0447\u0435\u043d\u0438\u0435"))
                    {
                        var value = td.Trim();
                        _cache[gtin] = value;
                        return value;
                    }
                }

                _log($"\u041f\u043e\u043b\u0435 'Максимальное значение переменной или номинальное значение фиксированной характеристики' \u043d\u0435 \u043d\u0430\u0439\u0434\u0435\u043d\u043e \u0434\u043b\u044f GTIN {gtin}");
                _cache[gtin] = "";
                return null;
            }
            finally
            {
                await Task.Delay(1000); // 1 sec delay between requests
            }
        }
    }

    // Helper to extract GTIN from DataMatrix string
    private static string? ExtractGtin(string dataMatrix)
    {
        // Format: 01{14 digits}21...
        var match = Regex.Match(dataMatrix, @"^01(\d{14})");
        if (match.Success)
            return match.Groups[1].Value;

        // Fallback: first 14-digit sequence
        match = Regex.Match(dataMatrix, @"(\d{14})");
        return match.Success ? match.Groups[1].Value : null;
    }

    private static string PxValuesFileName => "px_values.txt";

    private void OpenPxValuesFile()
    {
        string path = Path.Combine(AppContext.BaseDirectory, PxValuesFileName);
        if (!File.Exists(path))
        {
            MessageBox.Show("\u0424\u0430\u0439\u043b px_values.txt \u043d\u0435 \u043d\u0430\u0439\u0434\u0435\u043d.", "Pdf2Csv", MessageBoxButtons.OK, MessageBoxIcon.Warning);
            return;
        }
        _pxValuesEdited = true;
        try { Process.Start(new ProcessStartInfo(path) { UseShellExecute = true }); } catch { }
    }

    private void LoadPxValues()
    {
        string path = Path.Combine(AppContext.BaseDirectory, PxValuesFileName);
        var values = new List<string>();

        if (File.Exists(path))
        {
            foreach (var raw in ReadLinesShared(path))
            {
                string v = raw.Trim();
                if (v.Length > 0 && !v.StartsWith("#"))
                    values.Add(v);
            }
        }

        if (values.Count == 0)
            values = new List<string> { "no", "1", "2", "4", "5", "10", "20", "50", "100" };

        _pxValueCombo.Items.Clear();
        _pxValueCombo.Items.AddRange(values.Cast<object>().ToArray());
        _pxValueCombo.SelectedIndex = values.Contains("no") ? values.IndexOf("no") : 0;
    }

    private void UpdatePxComboState()
    {
        bool ncActive = _ncCheckBox.Checked;
        _pxValueCombo.Enabled = !ncActive;
        _pxValueCombo.Visible = !ncActive;
    }

    private async Task ProcessDecodedValuesAsync(Decoder.DecodeResult res, string csvPath, string pdfName)
    {
        if (!_ncCheckBox.Checked)
        {
            // Manual mode: append fixed value from dropdown to every row
            string pxValue = _pxValueCombo.SelectedItem?.ToString() ?? "no";
            if (pxValue == "no" || pxValue.Length == 0)
            {
                // "no" - leave rows unchanged
                File.WriteAllText(csvPath, string.Join("\n", res.Values), new UTF8Encoding(false));
                return;
            }

            var manualLines = new List<string>();
            foreach (var val in res.Values)
                manualLines.Add(val + '\u001D' + "30" + pxValue);

            _logBox.AppendText($"\u0414\u043e\u0431\u0430\u0432\u043b\u0435\u043d\u043e \u041f\u0425={pxValue} \u043a\u043e \u0432\u0441\u0435\u043c \u0441\u0442\u0440\u043e\u043a\u0430\u043c ({manualLines.Count})\r\n");
            File.WriteAllText(csvPath, string.Join("\n", manualLines), new UTF8Encoding(false));
            return;
        }

        var client = new NationalCatalogClient(_httpClient, msg => _logBox.AppendText(msg + "\r\n"));
        var outputLines = new List<string>();

        foreach (var val in res.Values)
        {
            string line = val;
            string? gtin = ExtractGtin(val);
            if (gtin != null)
            {
                string? maxValue = await client.GetMaxValueAsync(gtin);
                if (!string.IsNullOrEmpty(maxValue))
                {
                    // Append GS (ASCII 29) + "30" + value
                    line = val + '\u001D' + "30" + maxValue;
                    _logBox.AppendText($"\u0421\u0432\u0435\u0440\u043a\u0430 \u0441 \u041d\u0426: GTIN {gtin} \u2192 \u041f\u0425={maxValue}\r\n");
                }
                else
                {
                    _logBox.AppendText($"\u041f\u0440\u0435\u0434\u0443\u043f\u0440\u0435\u0436\u0435\u043d\u0438\u0435: GTIN {gtin} \u043d\u0435 \u043d\u0430\u0439\u0434\u0435\u043d \u0438\u043b\u0438 \u043f\u043e\u043b\u0435 \u043f\u0443\u0441\u0442\u043e\u0435 \u2014 \u0441\u0442\u0440\u043e\u043a\u0430 \u0431\u0435\u0437 \u0438\u0437\u043c\u0435\u043d\u0435\u043d\u0438\u0439\r\n");
                }
            }
            outputLines.Add(line);
        }

        File.WriteAllText(csvPath, string.Join("\n", outputLines), new UTF8Encoding(false));
    }

    private static string ReadCurrentVersion()
    {
        string versionPath = Path.Combine(AppContext.BaseDirectory, "version.txt");
        if (!File.Exists(versionPath))
            return "0.0.010";
        return File.ReadAllText(versionPath).Trim('\uFEFF').Trim();
    }

    private static async Task<string> FetchRemoteVersionAsync()
    {
        // FtpWebRequest is used because HttpClient does not support ftp://
        return await Task.Run(() =>
        {
            var req = (FtpWebRequest)WebRequest.Create("ftp://maksto.ucoz.ua/uploads/Pdf2Csv/version.txt");
            req.Method = WebRequestMethods.Ftp.DownloadFile;
            req.Credentials = new NetworkCredential("amaksto", "adminn");
            req.UsePassive = true;
            req.Timeout = 60000;
            using var resp = (FtpWebResponse)req.GetResponse();
            using var sr = new StreamReader(resp.GetResponseStream());
            return sr.ReadToEnd().Trim('\uFEFF').Trim().TrimEnd('\r', '\n');
        });
    }

    private static bool IsValidVersion(string version)
    {
        if (string.IsNullOrWhiteSpace(version))
            return false;
        var parts = version.Trim('\uFEFF').Trim().Split('.');
        return parts.Length > 0 && parts.All(p => int.TryParse(p, out int n) && n >= 0);
    }

    private void MarkUpdateCheckFailed()
    {
        _updateBlinkTimer.Stop();
        _updateBlinkHighlight = false;
        _updateBtn.BackColor = UpdateErrorColor;
        _toolTip.SetToolTip(_updateBtn, "\u041d\u0435 \u0443\u0434\u0430\u043b\u043e\u0441\u044c \u043f\u043e\u043b\u0443\u0447\u0438\u0442\u044c \u0438\u043d\u0444\u043e\u0440\u043c\u0430\u0446\u0438\u044e \u043e\u0431 \u043e\u0431\u043d\u043e\u0432\u043b\u0435\u043d\u0438\u0438 \u0441 FTP \u2014 \u043d\u0430\u0436\u043c\u0438\u0442\u0435 Update \u0434\u043b\u044f \u043f\u043e\u0432\u0442\u043e\u0440\u0430");
    }

    private void StartUpdateBlink(string remoteVersion)
    {
        _updateBlinkHighlight = true;
        _updateBtn.BackColor = UpdateAvailableColor;
        _toolTip.SetToolTip(_updateBtn, $"\u0414\u043e\u0441\u0442\u0443\u043f\u043d\u0430 \u043d\u043e\u0432\u0430\u044f \u0432\u0435\u0440\u0441\u0438\u044f v{remoteVersion} \u2014 \u043d\u0430\u0436\u043c\u0438\u0442\u0435 Update");
        _updateBlinkTimer.Start();
    }

    private void StopUpdateBlink()
    {
        _updateBlinkTimer.Stop();
        _updateBlinkHighlight = false;
        _updateBtn.BackColor = UpdateButtonColor;
        _toolTip.SetToolTip(_updateBtn, "\u041f\u0440\u043e\u0432\u0435\u0440\u0438\u0442\u044c \u0438 \u0443\u0441\u0442\u0430\u043d\u043e\u0432\u0438\u0442\u044c \u043e\u0431\u043d\u043e\u0432\u043b\u0435\u043d\u0438\u0435");
    }

    private async Task CheckForNewVersionOnStartupAsync()
    {
        try
        {
            string remoteVersion = await FetchRemoteVersionAsync();
            if (!IsValidVersion(remoteVersion))
            {
                MarkUpdateCheckFailed();
                return;
            }
            if (CompareVersions(remoteVersion, _currentVersion) > 0)
                StartUpdateBlink(remoteVersion);
            else
                StopUpdateBlink();
        }
        catch
        {
            // FTP unavailable - show red Update button so the user can retry manually
            MarkUpdateCheckFailed();
        }
    }

    private async void OnUpdateClick(object? sender, EventArgs e)
    {
        string originalText = _updateBtn.Text;
        StopUpdateBlink();
        _updateBtn.Enabled = false;
        _updateBtn.Text = "Проверка...";
        _logBox.AppendText("\r\nПроверка обновлений...\r\n");

        try
        {
            string zipUrl = "ftp://maksto.ucoz.ua/uploads/Pdf2Csv/Pdf2Csv_latest.zip";

            // Get current version
            string currentVersion = _currentVersion;

            // Fetch remote version using FtpWebRequest (HttpClient doesn't support FTP)
            string remoteVersion = await FetchRemoteVersionAsync();

            _logBox.AppendText($"Текущая версия: {currentVersion}\r\n");
            _logBox.AppendText($"Доступная версия: {remoteVersion}\r\n");

            if (!IsValidVersion(remoteVersion))
            {
                _logBox.AppendText("Не удалось получить корректную информацию об обновлении.\r\n");
                MarkUpdateCheckFailed();
                return;
            }

            if (CompareVersions(remoteVersion, currentVersion) <= 0)
            {
                _logBox.AppendText("Обновлений нет.\r\n");
                MessageBox.Show("Обновлений нет.", "Обновление", MessageBoxButtons.OK, MessageBoxIcon.Information);
                return;
            }

            _logBox.AppendText($"Найдено обновление: {currentVersion} \u2192 {remoteVersion}\r\n");
            _logBox.AppendText("Загрузка архива...\r\n");

            string tempZip = Path.Combine(Path.GetTempPath(), "Pdf2Csv_update.zip");
            await Task.Run(() =>
            {
                var req = (FtpWebRequest)WebRequest.Create(zipUrl);
                req.Method = WebRequestMethods.Ftp.DownloadFile;
                req.Credentials = new NetworkCredential("amaksto", "adminn");
                req.UsePassive = true;
                req.Timeout = 300000;
                using var resp = (FtpWebResponse)req.GetResponse();
                using var stream = resp.GetResponseStream();
                using var fs = File.Create(tempZip);
                stream.CopyTo(fs);
            });

            _logBox.AppendText($"Архив скачан: {tempZip}\r\n");
            _logBox.AppendText("Распаковка...\r\n");

            string extractDir = Path.Combine(Path.GetTempPath(), "Pdf2Csv_update");
            if (Directory.Exists(extractDir))
                Directory.Delete(extractDir, true);
            Directory.CreateDirectory(extractDir);

            await Task.Run(() => System.IO.Compression.ZipFile.ExtractToDirectory(tempZip, extractDir, true));

            _logBox.AppendText("Замена файлов (через хелпер)...\r\n");

            // Create helper batch file to replace files after app exits
            string helperPath = Path.Combine(Path.GetTempPath(), "Pdf2Csv_UpdateHelper.cmd");
            string appDir = AppContext.BaseDirectory;
            string helperContent = $@"@echo off
timeout /t 10 /nobreak >nul
xcopy /Y /I /E /H /K /R ""{extractDir}\*"" ""{appDir}"" 2>nul
start """" ""{Process.GetCurrentProcess().MainModule?.FileName}""
";
            await File.WriteAllTextAsync(helperPath, helperContent, new UTF8Encoding(false)); // UTF-8 without BOM for cmd

            _logBox.AppendText("Запуск хелпера и закрытие программы...\r\n");

            MessageBox.Show($"Обновление до версии {remoteVersion} будет установлено после перезапуска.\r\nПрограмма будет автоматически перезапущена.", "Обновление", MessageBoxButtons.OK, MessageBoxIcon.Information);

            // Launch helper and exit
            Process.Start(new ProcessStartInfo
            {
                FileName = "cmd.exe",
                Arguments = $"/c \"{helperPath}\"",
                UseShellExecute = true,
                CreateNoWindow = false
            });
            Environment.Exit(0);
        }
        catch (Exception ex)
        {
            _logBox.AppendText($"Ошибка обновления: {ex.Message}\r\n");
            MarkUpdateCheckFailed();
            MessageBox.Show($"Ошибка: {ex.Message}", "Ошибка", MessageBoxButtons.OK, MessageBoxIcon.Error);
        }
        finally
        {
            _updateBtn.Enabled = true;
            _updateBtn.Text = originalText;
        }
    }

    private static int CompareVersions(string v1, string v2)
    {
        var p1 = v1.Trim('\uFEFF').Split('.').Select(int.Parse).ToArray();
        var p2 = v2.Trim('\uFEFF').Split('.').Select(int.Parse).ToArray();
        for (int i = 0; i < Math.Max(p1.Length, p2.Length); i++)
        {
            int n1 = i < p1.Length ? p1[i] : 0;
            int n2 = i < p2.Length ? p2[i] : 0;
            if (n1 != n2) return n1.CompareTo(n2);
        }
        return 0;
    }
}




