#if NET8_0_OR_GREATER
using Microsoft.AspNetCore.Builder;
using Microsoft.AspNetCore.Http;
using Microsoft.Extensions.DependencyInjection;
using System.Text.Json;

namespace CasSystem.Client;

/// <summary>
/// ASP.NET Core middleware for CAS authentication.
/// </summary>
/// <example>
/// // In Program.cs or Startup.cs
/// builder.Services.AddCasClient(new CasConfig { ... });
/// builder.Services.AddDistributedMemoryCache();
/// builder.Services.AddSession();
/// app.UseSession();
/// app.UseCasAuth(new[] { "/dashboard", "/admin" });
/// </example>
/// <remarks>
/// A request that signs in with a Bearer token starts from an empty session, and the user is
/// stored in it as <c>cas_user</c>. The token is not stored. ASP.NET Core cannot give an
/// existing session a new id, so the id stays the same.
/// </remarks>
public class CasAuthMiddleware
{
    private readonly RequestDelegate _next;
    private readonly CasClient _casClient;
    private readonly string[] _protectedPaths;
    private readonly string _loginUrl;
    private readonly string[]? _requiredRoles;

    public CasAuthMiddleware(
        RequestDelegate next,
        CasClient casClient,
        string[]? protectedPaths = null,
        string loginUrl = "/auth/login",
        string[]? requiredRoles = null)
    {
        _next = next;
        _casClient = casClient;
        _protectedPaths = protectedPaths ?? new[] { "/dashboard", "/admin" };
        _loginUrl = loginUrl;
        _requiredRoles = requiredRoles;
    }

    public async Task InvokeAsync(HttpContext context)
    {
        var path = context.Request.Path.Value ?? "";
        if (!IsProtected(path) && !IsProtected(AsFilePath(path)))
        {
            await _next(context);
            return;
        }

        // Check session
        var casUser = ReadUser(context.Session.GetString("cas_user"));

        // Check Authorization header
        if (casUser == null)
        {
            var authHeader = context.Request.Headers["Authorization"].FirstOrDefault();
            if (authHeader?.StartsWith("Bearer ") == true)
            {
                var token = authHeader[7..];
                casUser = _casClient.GetUserFromToken(token);
                casUser ??= await _casClient.ValidateTokenAsync(token);

                if (casUser != null)
                {
                    // Nothing planted in the session before this sign-in may survive it.
                    context.Session.Clear();
                    context.Session.SetString("cas_user", JsonSerializer.Serialize(casUser));
                }
            }
        }

        if (casUser == null)
        {
            if (context.Request.Headers["Accept"].Any(a => a?.Contains("application/json") == true))
            {
                context.Response.StatusCode = 401;
                context.Response.ContentType = "application/json";
                await context.Response.WriteAsync("{\"error\":\"Authentication required\"}");
                return;
            }
            context.Response.Redirect(LoginRedirect(path));
            return;
        }

        // Check roles
        if (_requiredRoles?.Length > 0 && !CasClient.UserHasAnyRole(casUser, _requiredRoles))
        {
            context.Response.StatusCode = 403;
            context.Response.ContentType = "application/json";
            await context.Response.WriteAsync("{\"error\":\"Insufficient permissions\"}");
            return;
        }

        context.Items["cas_user"] = casUser;
        await _next(context);
    }

    private bool IsProtected(string path) =>
        _protectedPaths.Any(p => path.StartsWith(p, StringComparison.OrdinalIgnoreCase));

    /// <summary>The path as the static file middleware reads it.</summary>
    /// <remarks>
    /// It finds <c>/admin/a.html</c> also as <c>//admin/a.html</c>, and on Windows as
    /// <c>/\admin/a.html</c> and <c>/x/..\admin/a.html</c>.
    /// </remarks>
    private static string AsFilePath(string path)
    {
        var names = new List<string>();
        foreach (var name in path.Split('/', '\\'))
        {
            if (name == "..") names.RemoveRange(Math.Max(0, names.Count - 1), Math.Min(1, names.Count));
            else if (name is not ("" or ".")) names.Add(name);
        }
        var end = names.Count > 0 && path[^1] is '/' or '\\' ? "/" : "";
        return "/" + string.Join('/', names) + end;
    }

    /// <summary>The user in the session, or null if the value is missing or is not a user as JSON.</summary>
    private static Dictionary<string, object>? ReadUser(string? json)
    {
        if (string.IsNullOrEmpty(json)) return null;
        try
        {
            return JsonSerializer.Deserialize<Dictionary<string, object>>(json);
        }
        catch (JsonException)
        {
            return null;
        }
    }

    /// <summary>Link to the login page that carries the requested path as <c>return_url</c>.</summary>
    /// <remarks>
    /// A path that a browser could read as another site (<c>//host</c>, <c>/\host</c>) or that
    /// holds control characters is replaced by <c>/</c>.
    /// </remarks>
    private string LoginRedirect(string path)
    {
        var leavesSite = !path.StartsWith('/')
            || path.StartsWith("//", StringComparison.Ordinal)
            || path.StartsWith("/\\", StringComparison.Ordinal);
        if (leavesSite || path.Any(char.IsControl)) path = "/";
        return $"{_loginUrl}?return_url={Uri.EscapeDataString(path)}";
    }
}

/// <summary>Extension methods for Program.cs or Startup.cs.</summary>
public static class CasServiceExtensions
{
    /// <summary>Add CAS SSO client to dependency injection.</summary>
    public static IServiceCollection AddCasClient(this IServiceCollection services, CasConfig config)
    {
        services.AddSingleton(config);
        services.AddSingleton<CasClient>();
        return services;
    }

    /// <summary>Let only signed-in users see the pages under these paths. Call it after UseSession().</summary>
    /// <param name="app">The application.</param>
    /// <param name="protectedPaths">Beginnings of the protected paths. The default is /dashboard and /admin.</param>
    /// <param name="loginUrl">Your page that starts the sign-in.</param>
    /// <param name="requiredRoles">
    /// The user needs one of these roles. One System sends no roles: your application adds them to
    /// the user that it stores in the session.
    /// </param>
    public static IApplicationBuilder UseCasAuth(
        this IApplicationBuilder app,
        string[]? protectedPaths = null,
        string loginUrl = "/auth/login",
        string[]? requiredRoles = null)
    {
        var casClient = app.ApplicationServices.GetRequiredService<CasClient>();
        return app.Use(next =>
            new CasAuthMiddleware(next, casClient, protectedPaths, loginUrl, requiredRoles).InvokeAsync);
    }

    /// <summary>Protect these paths, like <see cref="UseCasAuth"/>.</summary>
    /// <remarks>
    /// Without this method, C# takes the array for the whole argument list of
    /// <c>UseMiddleware&lt;CasAuthMiddleware&gt;(new[] { "/reports" })</c>. "/reports" is then
    /// the login address, and nothing protects it.
    /// </remarks>
    public static IApplicationBuilder UseMiddleware<TMiddleware>(this IApplicationBuilder app, string[] protectedPaths)
        where TMiddleware : CasAuthMiddleware =>
        app.UseMiddleware<TMiddleware>(new object[] { protectedPaths });
}
#endif
