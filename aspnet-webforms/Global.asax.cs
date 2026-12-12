using System;
using System.Web;

namespace Planung.WebForms
{
    /// <summary>
    /// Application-level startup hooks for the classic ASP.NET Web Forms host.
    /// Keep cross-cutting configuration here; business rules belong in services.
    /// </summary>
    public class Global : HttpApplication
    {
        protected void Application_Start(object sender, EventArgs e)
        {
            // The application is intentionally only a scaffold at this stage.
            // Register routes, providers and security services after the target
            // IIS/.NET Framework and database versions have been confirmed.
        }
    }
}
