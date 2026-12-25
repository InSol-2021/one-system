# .NET CAS Client

A .NET library for seamless integration with One System CAS (Central Authentication Service) SSO servers. Multi-targets `.NET 8`, `.NET Standard 2.0`, and `.NET Framework 4.8`.

## Features

- 🔐 **Single sign-on**: your server checks the token of each sign-in with One System
- 👥 **ASP.NET Core middleware**: protects pages, and checks roles that your application gives to its users
- ⚡ **Async/await**: every request to One System is asynchronous
- 💉 **Dependency injection**: `AddCasClient()` and `UseCasAuth()`
- 🔄 **Optional token cache**: in memory, thread-safe and off by default; see [What this SDK stores](#what-this-sdk-stores)

## Requirements

- **.NET 8** (`net8.0`) — includes `CasClient`, `CasConfig`, `CasAuthMiddleware`, and the extension methods `AddCasClient()` and `UseCasAuth()`.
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

### 1. Program.cs

This is a complete application. Enter your own addresses and secret.

```csharp
using System.Text.Json;
using CasSystem.Client;

var builder = WebApplication.CreateBuilder(args);

builder.Services.AddCasClient(new CasConfig
{
    ServerUrl = "https://your-cas-server.com",
    ClientId = "your_client_id",
    ClientSecret = "your_client_secret",
    CallbackUrl = "https://your-app.com/cas/callback",
});

// Sessions need a cache. This one is in the memory of the process.
builder.Services.AddDistributedMemoryCache();
builder.Services.AddSession();
builder.Services.AddControllers();

var app = builder.Build();

// A sign-in must start a new session. Without the old cookie, UseSession() does that.
app.Use((ctx, next) =>
{
    if (ctx.Request.Path.StartsWithSegments("/cas/callback")) ctx.Request.Headers.Remove("Cookie");
    return next(ctx);
});
app.UseSession();

// Everything under these paths needs a signed-in user.
app.UseCasAuth(new[] { "/dashboard", "/api/dashboard" });
// Only for users with the role "admin". The callback below adds the role.
app.UseCasAuth(new[] { "/admin" }, requiredRoles: new[] { "admin" });

app.MapGet("/auth/login", (CasClient cas) => Results.Redirect(cas.GetLoginUrl()));

// The One System ids of your administrators. Read them from your own database.
var administrators = new HashSet<string> { "7", "12" };

// The callback address that you registered at One System
app.MapGet("/cas/callback", async (string token, CasClient cas, HttpContext ctx) =>
{
    // A token works once: store the user, not the token.
    var user = await cas.ValidateTokenAsync(token);
    if (user == null) return Results.Unauthorized();
    if (administrators.Contains(user["id"].ToString()!)) user["roles"] = new[] { "admin" };

    // The middleware expects the user as JSON under this name.
    ctx.Session.SetString("cas_user", JsonSerializer.Serialize(user));
    return Results.Redirect("/dashboard");
});

app.MapPost("/auth/logout", (HttpContext ctx) =>
{
    ctx.Session.Clear();
    return Results.Redirect("/");
});

app.MapGet("/dashboard", (HttpContext ctx) => Results.Json(new { user = ctx.Items["cas_user"] }));
app.MapControllers();

app.Run();
```

`UseCasAuth(protectedPaths, loginUrl, requiredRoles)` protects every address that begins with one of
the paths, in upper or lower case. Without paths, it protects `/dashboard` and `/admin`. Without
`loginUrl`, it sends people to `/auth/login`. Requests that accept `application/json` get `401`
instead. Call it after `UseSession()` and before `UseStaticFiles()`, so that it also protects files.

**Roles.** One System does not send roles. Role checks refuse everybody unless your application
adds a role to the user itself. The callback above does that for people who sign in with the
browser. A user who signs in with a Bearer token gets no role, so a path that needs a role answers
`403`. Protect such addresses without `requiredRoles`, and check the user in your own code.

**Linked accounts.** People can connect their One System account with an account they already have
in your application. One System then sends the name of that account in both `username` and
`email`, together with `is_linked: true`. So `email` is not always an address. Look for an existing
account of your own by name only if `is_linked` is `true`; otherwise recognise people by `id`,
which never changes.

**The requested page.** One System always returns to the callback address that you registered. The
middleware adds the path that somebody asked for to your login address, as `return_url`. To go back
there, keep it when `/auth/login` is called, for example in a cookie that lives for a few minutes,
and use it at the end of the callback. The code above drops the cookies of the callback request, so
read it before that. Accept only a path that starts with `/` and a letter or digit, because anybody
can write another address there.

**Signing out** of your application does not end the session at One System. To end that too, send
the browser to `{CAS URL}/auth/logout`, where the person confirms it.

### 2. Controllers

`"/api/dashboard"` is among the protected paths above. Without that, `cas_user` is always missing here.

```csharp
using Microsoft.AspNetCore.Mvc;

[ApiController]
[Route("api/[controller]")]
public class DashboardController : ControllerBase
{
    [HttpGet]
    public IActionResult Index()
    {
        var user = HttpContext.Items["cas_user"] as Dictionary<string, object>;
        if (user == null) return Unauthorized();
        return Ok(new { user });
    }
}
```

### 3. Without the middleware

```csharp
var cas = new CasClient(new CasConfig
{
    ServerUrl = "https://your-cas-server.com",
    ClientId = "your_client_id",
    ClientSecret = "your_client_secret",
});

// The address that starts a sign-in
var loginUrl = cas.GetLoginUrl();

// Check the token that One System adds to your callback address
var user = await cas.ValidateTokenAsync(token);
if (user != null)
{
    var id = user["id"].ToString();
    var username = user["username"].ToString();
}
```

### 4. .NET Framework 4.8 (ASP.NET MVC)

```csharp
using System.Threading.Tasks;
using System.Web.Mvc;
using System.Web.Security;
using CasSystem.Client;

public class AuthController : Controller
{
    private static readonly CasClient Cas = new CasClient(new CasConfig
    {
        ServerUrl = "https://your-cas-server.com",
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

        // This cookie is the sign-in. ASP.NET cannot give an existing session a new id.
        FormsAuthentication.SetAuthCookie(user["id"].ToString(), false);
        return RedirectToAction("Index", "Home");
    }

    [HttpPost]
    public ActionResult Logout()
    {
        FormsAuthentication.SignOut();
        Session.Abandon();
        return Redirect("/");
    }
}
```

Protect your controllers with `[Authorize]`. `User.Identity.Name` is then the One System id of the
person. Forms authentication must be on in `Web.config`:

```xml
<system.web>
  <authentication mode="Forms">
    <forms loginUrl="~/Auth/Login" requireSSL="true" />
  </authentication>
</system.web>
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

Anybody can call this address, not only the CAS server. Limit failed attempts per username, as on
your own login page, and give the same reply for an unknown username and a wrong password. If your
users do not link accounts, leave the endpoint out.

## API Reference

| Method | Description |
|--------|-------------|
| `GetLoginUrl()` | The address that starts a sign-in. `GetLoginUrl(returnUrl)` gives the same: the argument is not sent |
| `GenerateSSOTokenAsync(username)` | Generate SSO token |
| `ValidateTokenAsync(token)` | Validate the token with the server. Returns the user as a dictionary with at least `id` and `username`, or `null`. Never answers from the cache |
| `GetUserFromToken(token)` | Get cached user data; `null` unless `TokenCacheTtlSeconds` is set. Never use it in a login callback |
| `LogoutAsync(token?)` | Remove `token` from the cache if you pass it, and call `POST /api/logout`. The call comes from your server, so it does not end the session in the browser |
| `UserHasRole(user, role)` | Does the user have this role? Works with the user in `HttpContext.Items["cas_user"]`; the roles come from your application |
| `UserHasAnyRole(user, roles)` | Does the user have one of these roles? |
| `UserHasAllRoles(user, roles)` | Does the user have all of these roles? |
| `UseCasAuth(paths?, loginUrl?, requiredRoles?)` | Protect pages, see [Program.cs](#1-programcs) |

## The connection to One System

- **Address.** `ServerUrl` may contain a path, as in `https://example.com/cas`. Use the address that
  answers directly, usually the one with `https://`. The client does not follow redirects, because
  they would hand token and client secret to another server. If there is one, the sign-in fails, and
  the log names the server it leads to.
- **Certificates** are always verified. `CasConfig.VerifySsl = false` has never had an effect and
  still has none; it stays so that existing code compiles. If your CAS server uses a private
  certificate authority, add that authority to the trust store of the machine.
- **Signature.** `EnableSignatureValidation` and `SignatureSecret` add an `X-Signature` header to the
  requests. One System ignores it.

## What this SDK stores

The SSO token is never stored or logged. Log lines hold an HTTP status or an error class.

| Where | What | How long | How to turn it off |
|-------|------|----------|--------------------|
| Your ASP.NET Core session, key `cas_user`. Its data is in your `IDistributedCache` | The user as sent by the server: id, username, email | Until the session is idle for `SessionOptions.IdleTimeout` (20 minutes by default) or cleared | `CasAuthMiddleware` writes it only when a request signs in with `Authorization: Bearer`. What your own callback stores is up to you |
| Memory of your process | Nothing by default. With `TokenCacheTtlSeconds`: the user, under the SHA-256 of the token, for at most 10,000 tokens | `TokenCacheTtlSeconds`, or until `LogoutAsync(token)`. Expired entries are deleted when the cache is next used | Leave `TokenCacheTtlSeconds` at 0 |

### The token cache

Set `TokenCacheTtlSeconds` only if your API clients send the same SSO token as
`Authorization: Bearer` on every call and cannot keep cookies:

```csharp
builder.Services.AddCasClient(new CasConfig { /* ... */ TokenCacheTtlSeconds = 600 });
```

`CasAuthMiddleware` then accepts a token again for that long after it was validated. The
risk: tokens arrive in your callback URL, so they are in browser histories and access logs,
and during that time a copy signs its holder in. Choose a short time. Each process has its
own cache, so with several instances a repeated token can still be refused.

## Session id and login

A login must give the browser a new session id. Otherwise someone who planted a session
cookie in the browser before the login shares the session after it (session fixation).

**ASP.NET Core cannot change the id of an existing session.** `CasAuthMiddleware` calls
`Session.Clear()` before it stores a user. That removes everything planted in the session,
but the id stays the same: whoever planted the cookie still shares the session after a
Bearer sign-in.

Your own callback can avoid the old id, as in [Program.cs](#1-programcs) above: drop the request's
cookies before `UseSession()` reads them. It then starts a new session and sends its cookie. Do the
same for every other route that signs a user in. Such a route then sees no cookies at all, so check
that it does not need one, for example for antiforgery.

`Session` in ASP.NET on .NET Framework has the same limit. Keep the sign-in in a forms
authentication cookie there, not in the session, as in the [sample](#4-net-framework-48-aspnet-mvc)
above.

## Upgrading

Changes since 2.1.0:

- **A list of paths as the only argument is now used.** Earlier versions took the path in
  `UseMiddleware<CasAuthMiddleware>(new[] { "/reports" })` for the login address: `/reports` was
  open to everybody, and only `/dashboard` and `/admin` were protected. Now exactly the paths in
  your list are protected, so add `/dashboard` and `/admin` if you need them. `UseCasAuth` does the
  same with named arguments.
- **More spellings of a path are protected.** `UseStaticFiles()` also answers to `//admin/a.html`,
  and on Windows to `/\admin/a.html`. Earlier versions let such requests pass.
- **`ServerUrl` keeps its path.** With `https://example.com/cas`, earlier versions sent token and
  client secret to `https://example.com/api/validate-token`.
- **Redirects are not followed.** If `ServerUrl` redirects, for example from `http://` to
  `https://`, enter the address it leads to.
- **A reply without `id` or `username` is refused**, and so is any status other than 200.
- **An unreadable `cas_user` in the session counts as signed out.** It was an error 500.
- **The token cache is off by default.** Earlier versions accepted a token again for 60
  minutes. Now a Bearer token signs in once, and the session cookie of that response carries
  the following requests. `TokenCacheTtlSeconds = 3600` restores the old behaviour, with the
  risk described above. Without it, `GetUserFromToken()` returns `null`.
- **Only `"valid": true` with a user object counts as a success.** Before, a reply without
  `valid`, or with any value other than `false`, was accepted.
- **No default signature secret.** With `EnableSignatureValidation = true` but no
  `SignatureSecret`, requests are now sent unsigned and a warning is logged. Earlier versions
  signed with the public string `default-signature-secret`. One System ignores the signature.
- **A Bearer sign-in empties the session first.** The session id stays the same, see above.
- **`return_url` is URL-encoded** in the redirect to your login page.
  `Request.Query["return_url"]` decodes it. A path that a browser could read as another site,
  such as `//example.com`, becomes `/`.
- **Log messages changed.** They no longer include exceptions, and a refused token is now
  logged as a warning with its HTTP status.
- **Cookies set by the CAS server are dropped** instead of being kept and sent back.

## Development

`dotnet test tests` runs the tests against a small CAS server on 127.0.0.1. The test project
is not part of the package.

## License

MIT
