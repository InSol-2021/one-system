using System.Security.Cryptography;
using System.Text;
using Microsoft.Extensions.Logging;
using Xunit;

namespace CasSystem.Client.Tests;

public sealed class CasClientTests : IAsyncLifetime
{
    private const string User = "{\"id\":7,\"username\":\"asha\"}";
    private const string Good = $"{{\"valid\":true,\"user\":{User}}}";

    private readonly RecordingLogger _log = new();
    private StubCas _cas = null!;

    public async Task InitializeAsync() => _cas = await StubCas.StartAsync();

    public async Task DisposeAsync() => await _cas.DisposeAsync();

    private CasClient Client() => new(_cas.Config, _log);

    private Task<Dictionary<string, object>?> ValidateReply(int status, string body)
    {
        _cas.ReplyOnce(status, body);
        return Client().ValidateTokenAsync("the-token");
    }

    [Fact]
    public async Task A_fresh_token_returns_its_user()
    {
        var user = await Client().ValidateTokenAsync(_cas.IssueToken());
        Assert.Equal("asha", user!["username"].ToString());
    }

    [Fact]
    public async Task A_used_token_is_refused()
    {
        var (client, token) = (Client(), _cas.IssueToken());
        await client.ValidateTokenAsync(token);
        Assert.Null(await client.ValidateTokenAsync(token));
        Assert.Equal(2, _cas.Requests.Count);
    }

    [Theory]
    [InlineData("\"true\"")]
    [InlineData("\"false\"")]
    [InlineData("1")]
    [InlineData("0")]
    [InlineData("null")]
    [InlineData("\"\"")]
    [InlineData("[true]")]
    [InlineData("{\"ok\":true}")]
    [InlineData("false")]
    public async Task Only_the_boolean_true_counts_as_valid(string valid) =>
        Assert.Null(await ValidateReply(200, $"{{\"valid\":{valid},\"user\":{User}}}"));

    [Fact]
    public async Task A_missing_valid_field_is_a_failure() =>
        Assert.Null(await ValidateReply(200, $"{{\"user\":{User}}}"));

    [Theory]
    [InlineData("{\"valid\":true}")]
    [InlineData("{\"valid\":true,\"user\":null}")]
    [InlineData("{\"valid\":true,\"user\":\"admin\"}")]
    [InlineData("{\"valid\":true,\"user\":1}")]
    [InlineData("{\"valid\":true,\"user\":[]}")]
    public async Task The_user_must_be_an_object(string body) => Assert.Null(await ValidateReply(200, body));

    [Theory]
    [InlineData("{}")]
    [InlineData("{\"id\":7}")]
    [InlineData("{\"username\":\"asha\"}")]
    [InlineData("{\"id\":null,\"username\":null}")]
    [InlineData("{\"id\":null,\"username\":\"asha\"}")]
    [InlineData("{\"id\":\"\",\"username\":\"asha\"}")]
    [InlineData("{\"id\":7,\"username\":null}")]
    [InlineData("{\"id\":7,\"username\":\"\"}")]
    [InlineData("{\"id\":7,\"username\":5}")]
    public async Task The_user_needs_an_id_and_a_name(string user)
    {
        _cas.ReplyOnce(200, $"{{\"valid\":true,\"user\":{user}}}");
        var config = _cas.Config;
        config.TokenCacheTtlSeconds = 60;
        var client = new CasClient(config);
        Assert.Null(await client.ValidateTokenAsync("the-token"));
        Assert.Null(client.GetUserFromToken("the-token"));
    }

    [Theory]
    [InlineData(301)]
    [InlineData(302)]
    [InlineData(303)]
    [InlineData(307)]
    [InlineData(308)]
    public async Task Redirects_are_not_followed(int status)
    {
        await using var other = await StubCas.StartAsync();
        var client = Client();

        _cas.RedirectOnce(status, $"{other.Url}/moved?token=the-token", Good);
        other.ReplyOnce(200, Good);
        Assert.Null(await client.ValidateTokenAsync("the-token"));

        _cas.RedirectOnce(status, $"{other.Url}/moved?token=the-token", "{\"token\":\"t\"}");
        other.ReplyOnce(200, "{\"token\":\"t\"}");
        Assert.Null(await client.GenerateSSOTokenAsync("asha"));

        Assert.Empty(other.Requests);
        var hint = $"HTTP {status}. It redirects to {other.Url}. "
            + "Set ServerUrl to the address that answers without a redirect";
        Assert.Equal([
            $"Warning CAS token validation refused: {hint}",
            $"Warning CAS SSO token generation refused: {hint}",
        ], _log.Lines);
    }

    [Theory]
    [InlineData("")]
    [InlineData("/")]
    public async Task A_path_in_the_server_url_is_kept(string end)
    {
        var config = _cas.Config;
        config.ServerUrl += "/cas" + end;
        var client = new CasClient(config);
        await client.ValidateTokenAsync(_cas.IssueToken());
        await client.GenerateSSOTokenAsync("asha");
        await client.LogoutAsync();
        Assert.Equal(["/cas/api/validate-token", "/cas/api/sso/token", "/cas/api/logout"],
            _cas.Requests.Select(request => request.Path));
    }

    [Theory]
    [InlineData(201, Good)]
    [InlineData(202, Good)]
    [InlineData(203, Good)]
    [InlineData(206, Good)]
    [InlineData(401, Good)]
    [InlineData(500, Good)]
    [InlineData(200, "not json")]
    [InlineData(200, "[true]")]
    [InlineData(200, "null")]
    [InlineData(200, "")]
    public async Task Errors_and_malformed_replies_are_failures(int status, string body) =>
        Assert.Null(await ValidateReply(status, body));

    [Fact]
    public async Task Nothing_is_kept_after_validation()
    {
        var (client, token) = (Client(), _cas.IssueToken());
        await client.ValidateTokenAsync(token);
        Assert.Null(client.GetUserFromToken(token));
    }

    [Fact]
    public async Task The_cache_option_keeps_the_user_for_the_middleware_only()
    {
        var config = _cas.Config;
        config.TokenCacheTtlSeconds = 60;
        var (client, token) = (new CasClient(config), _cas.IssueToken());
        await client.ValidateTokenAsync(token);
        Assert.Equal("asha", client.GetUserFromToken(token)!["username"].ToString());
        Assert.Null(await client.ValidateTokenAsync(token));

        await client.ValidateTokenAsync("unknown");
        Assert.Null(client.GetUserFromToken("unknown"));

        await client.LogoutAsync(token);
        Assert.Null(client.GetUserFromToken(token));
    }

    [Fact]
    public async Task Cookies_set_by_the_CAS_server_are_not_sent_back()
    {
        var client = Client();
        await client.ValidateTokenAsync(_cas.IssueToken());
        await client.ValidateTokenAsync(_cas.IssueToken());
        Assert.DoesNotContain("Cookie", _cas.Requests.Last().Headers.Keys);
    }

    [Fact]
    public async Task No_signature_is_sent_without_a_secret()
    {
        var unset = _cas.Config;
        var (empty, missing) = (_cas.Config, _cas.Config);
        empty.SignatureSecret = "";
        missing.SignatureSecret = null!;
        foreach (var config in new[] { unset, empty, missing })
        {
            config.EnableSignatureValidation = true;
            Assert.NotNull(await new CasClient(config).ValidateTokenAsync(_cas.IssueToken()));
            Assert.DoesNotContain("X-Signature", _cas.Requests.Last().Headers.Keys);
        }
    }

    [Fact]
    public async Task The_configured_secret_signs_the_request()
    {
        var config = _cas.Config;
        (config.EnableSignatureValidation, config.SignatureSecret) = (true, "s3cret");
        await new CasClient(config).ValidateTokenAsync(_cas.IssueToken());

        var sent = _cas.Requests.Last();
        var payload = $"POST|/api/validate-token|{sent.Body}|{sent.Headers["X-Timestamp"]}|{StubCas.ClientId}";
        var hash = HMACSHA256.HashData(Encoding.UTF8.GetBytes("s3cret"), Encoding.UTF8.GetBytes(payload));
        Assert.Equal("sha256=" + Convert.ToHexString(hash).ToLowerInvariant(), sent.Headers["X-Signature"]);
    }

    [Fact]
    public async Task A_refusal_logs_the_status_only()
    {
        await ValidateReply(401, $"{{\"error\":\"refused\",\"user\":{User}}}");
        Assert.Equal(["Warning CAS token validation refused: HTTP 401"], _log.Lines);
    }

    [Fact]
    public async Task An_exception_logs_its_class_only()
    {
        var client = Client();
        await _cas.DisposeAsync();
        await client.ValidateTokenAsync("the-token");
        await client.LogoutAsync("the-token");
        await client.GenerateSSOTokenAsync("asha");
        Assert.Equal([
            "Error CAS token validation failed: HttpRequestException",
            "Error CAS logout failed: HttpRequestException",
            "Error CAS SSO token generation failed: HttpRequestException",
        ], _log.Lines);
    }

    [Fact]
    public void The_login_url_sends_only_the_client_id_and_prefers_the_public_host()
    {
        var config = _cas.Config;
        config.PublicUrl = "https://sso.example.test/";
        Assert.Equal("https://sso.example.test/sso/login?client_id=test-client",
            new CasClient(config).GetLoginUrl("/ignored"));
    }

    private sealed class RecordingLogger : ILogger<CasClient>
    {
        public List<string> Lines { get; } = [];

        public IDisposable? BeginScope<TState>(TState state) where TState : notnull => null;

        public bool IsEnabled(LogLevel level) => true;

        public void Log<TState>(LogLevel level, EventId id, TState state, Exception? exception,
            Func<TState, Exception?, string> format) => Lines.Add($"{level} {format(state, exception)} {exception}".TrimEnd());
    }
}
