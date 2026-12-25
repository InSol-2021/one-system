using System.Net;
using System.Net.Http;
using System.Security.Cryptography;
using System.Text;
using System.Text.Json;
using Microsoft.Extensions.Logging;

namespace CasSystem.Client;

/// <summary>
/// CAS SSO Client for .NET applications.
/// </summary>
/// <example>
/// var config = new CasConfig { ServerUrl = "https://your-cas-server.com", ClientId = "id", ClientSecret = "secret" };
/// var cas = new CasClient(config);
/// var user = await cas.ValidateTokenAsync(token);
/// </example>
public class CasClient
{
    private readonly CasConfig _config;
    private readonly HttpClient _http;
    private readonly ILogger<CasClient>? _logger;
    private readonly TokenCache _tokenCache;

    public CasClient(CasConfig config, ILogger<CasClient>? logger = null)
    {
        _config = config ?? throw new ArgumentNullException(nameof(config));
        _logger = logger;

        if (string.IsNullOrEmpty(config.ServerUrl)) throw new ArgumentException("ServerUrl is required");
        if (string.IsNullOrEmpty(config.ClientId)) throw new ArgumentException("ClientId is required");
        if (string.IsNullOrEmpty(config.ClientSecret)) throw new ArgumentException("ClientSecret is required");

        // These calls carry no user state, so cookies the CAS server sets are dropped.
        // A redirect would hand token and client secret to another server.
        _http = new HttpClient(new HttpClientHandler { UseCookies = false, AllowAutoRedirect = false })
        {
            // The slash at the end keeps a path in ServerUrl, as in https://example.com/cas.
            BaseAddress = new Uri(config.ServerUrl.TrimEnd('/') + "/"),
            Timeout = TimeSpan.FromSeconds(config.TimeoutSeconds)
        };
        _http.DefaultRequestHeaders.Add("Accept", "application/json");

        _tokenCache = new TokenCache(config.TokenCacheTtlSeconds);
        if (config.EnableSignatureValidation && !SignsRequests)
            _logger?.LogWarning("CAS request signing is on but SignatureSecret is empty: requests are sent unsigned");
    }

    /// <summary>Generate CAS SSO login URL.</summary>
    /// <remarks>
    /// The CAS server uses the client's registered callback_url; the browser is
    /// 302-redirected there with the token appended as {callback_url}?token={JWT}.
    /// The protocol login endpoint only requires client_id.
    ///
    /// This redirect is followed by the user's BROWSER, so it is built from the
    /// public-facing <see cref="CasConfig.PublicUrl"/> when set (split-horizon
    /// deployments), falling back to the internal <see cref="CasConfig.ServerUrl"/>.
    /// Server-to-server validation continues to use <see cref="CasConfig.ServerUrl"/>.
    /// </remarks>
    public string GetLoginUrl(string? returnUrl = null)
    {
        var loginBase = string.IsNullOrEmpty(_config.PublicUrl) ? _config.ServerUrl : _config.PublicUrl;
        return $"{loginBase.TrimEnd('/')}/sso/login?client_id={Uri.EscapeDataString(_config.ClientId)}";
    }

    /// <summary>Generate SSO token for a user via client credentials.</summary>
    /// <remarks>
    /// The token is returned for immediate use. The SDK does not keep it, and you should not
    /// store or log it either.
    /// </remarks>
    public async Task<Dictionary<string, object>?> GenerateSSOTokenAsync(string username)
    {
        try
        {
            var timestamp = DateTimeOffset.UtcNow.ToUnixTimeSeconds();
            var requestData = new Dictionary<string, string>
            {
                ["client_id"] = _config.ClientId,
                ["client_secret"] = _config.ClientSecret,
                ["username"] = username
            };

            var request = CreateRequest(HttpMethod.Post, "/api/sso/token", requestData, timestamp);
            var response = await _http.SendAsync(request);

            if (response.IsSuccessStatusCode)
            {
                var json = await response.Content.ReadAsStringAsync();
                var data = JsonSerializer.Deserialize<Dictionary<string, object>>(json);
                if (data != null && data.ContainsKey("token")) return data;
            }
            _logger?.LogWarning("CAS SSO token generation refused: HTTP {Status}{Redirect}",
                (int)response.StatusCode, RedirectHint(response));
            return null;
        }
        catch (Exception ex)
        {
            _logger?.LogError("CAS SSO token generation failed: {Error}", ex.GetType().Name);
            return null;
        }
    }

    /// <summary>Validate SSO token with CAS server.</summary>
    /// <remarks>
    /// Always asks the server and never answers from the cache. The server accepts each token
    /// once, so a replayed callback URL returns null. The token has no use after this call:
    /// keep the user in your session, not the token.
    /// </remarks>
    public async Task<Dictionary<string, object>?> ValidateTokenAsync(string token)
    {
        try
        {
            var timestamp = DateTimeOffset.UtcNow.ToUnixTimeSeconds();
            var requestData = new Dictionary<string, string>
            {
                ["token"] = token,
                ["client_id"] = _config.ClientId,
                ["client_secret"] = _config.ClientSecret
            };

            var request = CreateRequest(HttpMethod.Post, "/api/validate-token", requestData, timestamp);
            var response = await _http.SendAsync(request);

            if (response.StatusCode == HttpStatusCode.OK)
            {
                var json = await response.Content.ReadAsStringAsync();
                using var doc = JsonDocument.Parse(json);
                // Success is exactly {"valid": true, "user": {"id": ..., "username": "...", ...}}.
                // A missing "valid", or any other value than true, is a failure.
                if (doc.RootElement.ValueKind == JsonValueKind.Object
                    && doc.RootElement.TryGetProperty("valid", out var valid) && valid.ValueKind == JsonValueKind.True
                    && doc.RootElement.TryGetProperty("user", out var userElem) && IsUser(userElem))
                {
                    var user = JsonSerializer.Deserialize<Dictionary<string, object>>(userElem.GetRawText())!;
                    _tokenCache.Put(token, user);
                    return user;
                }
            }
            _logger?.LogWarning("CAS token validation refused: HTTP {Status}{Redirect}",
                (int)response.StatusCode, RedirectHint(response));
            return null;
        }
        catch (Exception ex)
        {
            _logger?.LogError("CAS token validation failed: {Error}", ex.GetType().Name);
            return null;
        }
    }

    /// <summary>Get cached user data from token.</summary>
    /// <remarks>
    /// Returns null unless <see cref="CasConfig.TokenCacheTtlSeconds"/> is set. This is for the
    /// Bearer branch of the middleware. Never use it in a login callback: it answers for tokens
    /// that were already used.
    /// </remarks>
    public Dictionary<string, object>? GetUserFromToken(string token) => _tokenCache.Get(token);

    /// <summary>Logout from CAS server.</summary>
    /// <remarks>
    /// The call comes from your server, not from the user's browser, so it does not end the
    /// user's session at One System. End your own session first. To end the other one too, send
    /// the browser to <c>{CAS URL}/auth/logout</c>, where the person confirms it.
    /// </remarks>
    /// <param name="token">
    /// Token to remove from the opt-in cache. It is not sent to the server, and there is no need
    /// to keep a token just for this call.
    /// </param>
    public async Task<bool> LogoutAsync(string? token = null)
    {
        try
        {
            if (token != null) _tokenCache.Evict(token);
            var response = await _http.PostAsync("api/logout", new StringContent("{}", Encoding.UTF8, "application/json"));
            return response.IsSuccessStatusCode;
        }
        catch (Exception ex)
        {
            _logger?.LogError("CAS logout failed: {Error}", ex.GetType().Name);
            return false;
        }
    }

    /// <summary>Check if user has a specific role.</summary>
    /// <remarks>
    /// One System sends no roles. The check fails unless your application has added
    /// <c>roles</c>, a list of strings, to the user that it stores in the session as JSON.
    /// </remarks>
    public static bool UserHasRole(Dictionary<string, object> user, string role)
    {
        if (user.TryGetValue("roles", out var rolesObj) && rolesObj is JsonElement elem)
            return elem.EnumerateArray().Any(r => r.GetString() == role);
        return false;
    }

    /// <summary>Check if user has any of the specified roles.</summary>
    public static bool UserHasAnyRole(Dictionary<string, object> user, params string[] roles)
    {
        if (user.TryGetValue("roles", out var rolesObj) && rolesObj is JsonElement elem)
        {
            var userRoles = new HashSet<string?>(elem.EnumerateArray().Select(r => r.GetString()));
            return roles.Any(r => userRoles.Contains(r));
        }
        return false;
    }

    /// <summary>Check if user has all specified roles.</summary>
    public static bool UserHasAllRoles(Dictionary<string, object> user, params string[] roles)
    {
        if (user.TryGetValue("roles", out var rolesObj) && rolesObj is JsonElement elem)
        {
            var userRoles = new HashSet<string?>(elem.EnumerateArray().Select(r => r.GetString()));
            return roles.All(r => userRoles.Contains(r));
        }
        return false;
    }

    // --- Internal ---

    private static bool IsUser(JsonElement user) =>
        user.ValueKind == JsonValueKind.Object
        && user.TryGetProperty("id", out var id) && id.ValueKind != JsonValueKind.Null && id.ToString() != ""
        && user.TryGetProperty("username", out var name) && name.ValueKind == JsonValueKind.String && name.GetString() != "";

    /// <summary>Empty unless the reply is a redirect.</summary>
    /// <remarks>The full address stays out of the log: it can hold the token.</remarks>
    private string RedirectHint(HttpResponseMessage response)
    {
        if ((int)response.StatusCode is < 300 or > 399 || response.Headers.Location is not { } location) return "";
        var target = new Uri(_http.BaseAddress!, location).GetComponents(UriComponents.SchemeAndServer, UriFormat.UriEscaped);
        return $". It redirects to {target}. Set ServerUrl to the address that answers without a redirect";
    }

    private bool SignsRequests =>
        _config.EnableSignatureValidation && !string.IsNullOrEmpty(_config.SignatureSecret);

    private HttpRequestMessage CreateRequest(HttpMethod method, string uri, Dictionary<string, string> data, long timestamp)
    {
        var json = JsonSerializer.Serialize(data);
        var req = new HttpRequestMessage(method, uri.TrimStart('/'))
        {
            Content = new StringContent(json, Encoding.UTF8, "application/json")
        };
        req.Headers.Add("X-Client-ID", _config.ClientId);
        req.Headers.Add("X-Timestamp", timestamp.ToString());

        if (SignsRequests)
            req.Headers.Add("X-Signature", GenerateSignature(method.Method, uri, json, timestamp));

        return req;
    }

    private string GenerateSignature(string method, string uri, string body, long timestamp)
    {
        var payload = $"{method}|{uri}|{body}|{timestamp}|{_config.ClientId}";
        using var hmac = new HMACSHA256(Encoding.UTF8.GetBytes(_config.SignatureSecret));
        var hash = hmac.ComputeHash(Encoding.UTF8.GetBytes(payload));
        return "sha256=" + ToHexLower(hash);
    }

    private static string ToHexLower(byte[] bytes)
    {
#if NET5_0_OR_GREATER
        return Convert.ToHexString(bytes).ToLowerInvariant();
#else
        return BitConverter.ToString(bytes).Replace("-", "").ToLowerInvariant();
#endif
    }
}
