namespace Pdf2Csv;

static class Program
{
    private static Mutex? _mutex;

    [STAThread]
    static void Main()
    {
        // Single instance guard
        bool createdNew;
        try
        {
            _mutex = new Mutex(true, @"Local\Pdf2Csv_SingleInstance", out createdNew);
        }
        catch (AbandonedMutexException)
        {
            createdNew = true;
        }

        if (!createdNew)
        {
            MessageBox.Show(
                "Приложение уже запущено.\r\n\r\nВторой экземпляр не может быть запущен.",
                "Pdf2Csv",
                MessageBoxButtons.OK,
                MessageBoxIcon.Warning);
            return;
        }

        try
        {
            ApplicationConfiguration.Initialize();
            Application.Run(new MainForm());
        }
        finally
        {
            if (_mutex != null)
            {
                try { _mutex.ReleaseMutex(); } catch { }
                _mutex.Dispose();
                _mutex = null;
            }
        }
    }
}
