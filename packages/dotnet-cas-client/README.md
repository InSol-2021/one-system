# .NET CAS Client

A .NET library for seamless integration with One System CAS (Central Authentication Service) SSO servers. Multi-targets `.NET 8`, `.NET Standard 2.0`, and `.NET Framework 4.8`.

## Features

- 🔐 **Secure SSO Authentication** — JWT token-based authentication
- 🛡️ **HMAC Signature Validation** — Request signing with SHA-256
- 👥 **Role-Based Access Control** — ASP.NET Core middleware for role protection
- ⚡ **Async/Await** — Fully asynchronous API
- 💉 **Dependency Injection** — Built-in service registration extensions
- 🔄 **Thread-Safe Caching** — ConcurrentDictionary token cache

## Requirements

- **.NET 8** (`net8.0`) — includes `CasClient`, `CasConfig`, `CasAuthMiddleware`, and `AddCasClient()` DI extensions.
- **.NET Framework 4.8** (`net48`) or **.NET Standard 2.0** (`netstandard2.0`) — includes `CasClient` and `CasConfig` for classic ASP.NET MVC / WebForms / console / service apps.

## Installation

### NuGet

```bash
dotnet add package CasSystem.Client
```

### Package Manager

```powershell
Install-Package CasSystem.Client
```

## How it works

1. **Browser SSO** — send the user to `GetLoginUrl()`, which builds
   `GET {ServerUrl}/sso/login?client_id={ClientId}`. The One System CAS server
   authenticates the user and 302-redirects the browser back to the registered
   `callback_url` with `?token={JWT}` appended.
2. **Server-to-server validation** — call `ValidateTokenAsync(token)`, which POSTs
   to `{ServerUrl}/api/validate-token` with `{ token, client_id, client_secret }`.
   On success the server returns `200 { valid: true, user: { id, username, email },
   expires_at }`. The token is **single-use** — validate it exactly once, then
   create your own session.
3. **Service-to-service issuance** — `GenerateSSOTokenAsync(username)` POSTs to
   `{ServerUrl}/api/sso/token` with `{ client_id, client_secret, username }` to mint
   a token for a user (the caller must be IP-whitelisted on the CAS server).

## Quick Start

### 1. Configure in Program.cs

```csharp
using CasSystem.Client;

var builder = WebApplication.CreateBuilder(args);

// Register CAS client
builder.Services.AddCasClient(new CasConfig
{
    ServerUrl = "https://your-cas-server.com",
    ClientId = "your_client_id",
    ClientSecret = "your_client_secret",
    CallbackUrl = "https://your-app.com/cas/callback",
});

builder.Services.AddSession();

var app = builder.Build();

app.UseSession();
app.UseMiddleware<CasAuthMiddleware>();

app.MapGet("/dashboard", (HttpContext ctx) =>
{
    var user = ctx.Items["cas_user"] as Dictionary<string, object>;
    return Results.Json(new { user });
});

app.Run();
```

### 2. Manual Authentication

```csharp
using CasSystem.Client;

var config = new CasConfig
{
    ServerUrl = "https://your-cas-server.com",
    ClientId = "your_client_id",
    ClientSecret = "your_client_secret",
};
var cas = new CasClient(config);

// Generate login URL
var loginUrl = cas.GetLoginUrl("https://your-app.com/dashboard");

// Validate token
var user = await cas.ValidateTokenAsync(token);
if (user != null)
{
    var username = user["username"].ToString();
}

// Role checks
bool isAdmin = CasClient.UserHasRole(user, "admin");

// Logout
await cas.LogoutAsync(token);
```

### 3. Controller Usage

```csharp
[ApiController]
[Route("api/[controller]")]
public class DashboardController : ControllerBase
{
    private readonly CasClient _cas;
    public DashboardController(CasClient cas) => _cas = cas;

    [HttpGet]
    public IActionResult Index()
    {
        var user = HttpContext.Items["cas_user"] as Dictionary<string, object>;
        if (user == null) return Unauthorized();
        return Ok(new { user });
    }
}
```

### 4. .NET Framework 4.8 (ASP.NET MVC) Example

```csharp
using System.Threading.Tasks;
using System.Web.Mvc;
using CasSystem.Client;

public class AuthController : Controller
{
    private static readonly CasClient Cas = new CasClient(new CasConfig
    {
        ServerUrl = "https://cas.muninfosys.com",
        ClientId = "your_client_id",
        ClientSecret = "your_client_secret",
        CallbackUrl = "https://your-app.com/Auth/Callback"
    });

    public ActionResult Login()
    {
        return Redirect(Cas.GetLoginUrl());
    }

    public async Task<ActionResult> Callback(string token)
    {
        if (string.IsNullOrEmpty(token)) return RedirectToAction("Login");

        var user = await Cas.ValidateTokenAsync(token);
        if (user == null) return new HttpStatusCodeResult(401, "Invalid CAS token");

        Session["cas_user"] = user;
        return RedirectToAction("Index", "Home");
    }
}
```

### 5. Credential Linking (`POST /auth/validate`)

When a user links a client account in the CAS dashboard whose username or email differs from their own CAS identity, CAS requires their password and validates it server-to-server by calling `POST {baseUrl}/auth/validate` with `{ "username": "...", "password": "..." }`.

Return `200 { "valid": true }` when the credentials match (and `401 { "valid": false }` otherwise):

```csharp
// ASP.NET MVC (.NET Framework 4.8) — Controllers/AuthController.cs
public class AuthController : Controller
{
    [AllowAnonymous]
    [HttpPost]
    public ActionResult Validate(string username, string password)
    {
        if (string.IsNullOrWhiteSpace(username) || string.IsNullOrWhiteSpace(password))
        {
            Response.StatusCode = 400;
            return Json(new { valid = false });
        }

        var user = _usrRepository.GetById(x => x.Usr_UID.ToLower() == username.Trim().ToLower());
        if (user == null || user.IsDeleted == true || user.IsActive != true ||
            !PasswordHelper.ValidatePassword(password, user.Usr_Pwd))
        {
            Response.StatusCode = 401;
            return Json(new { valid = false });
        }

        return Json(new { valid = true });
    }
}
```

> Note: This endpoint is called server-to-server from the CAS server (using your registered `callback_url` host or `server_config.validation_url`), so it must be reachable from CAS and exempt from CSRF anti-forgery tokens.

## API Reference

| Method | Description |
|--------|-------------|
| `GetLoginUrl(returnUrl?)` | Generate CAS login URL |
| `GenerateSSOTokenAsync(username)` | Generate SSO token |
| `ValidateTokenAsync(token)` | Validate token, returns user dict |
| `GetUserFromToken(token)` | Get cached user data |
| `LogoutAsync(token?)` | Logout from CAS server |
| `UserHasRole(user, role)` | Check single role |
| `UserHasAnyRole(user, roles)` | Check any of roles |
| `UserHasAllRoles(user, roles)` | Check all roles |

## License

MIT
