using System;
using System.Web;
using System.Web.UI;

namespace Planung.WebForms
{
    /// <summary>
    /// Minimal landing page used to verify that the Web Forms application
    /// starts on the selected IIS/.NET Framework environment.
    /// It does not expose configuration secrets or database information.
    /// </summary>
    public partial class DefaultPage : Page
    {
        protected void Page_Load(object sender, EventArgs e)
        {
            if (!IsPostBack)
            {
                // HttpRuntime.TargetFramework reports the configured ASP.NET
                // target; Environment.Version would report the CLR version only.
                RuntimeInfo.Text = Server.HtmlEncode(
                    "ASP.NET / " + HttpRuntime.TargetFramework);
            }
        }
    }
}
