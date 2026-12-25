using System.Collections.Concurrent;
using System.Net;
using System.Security.Cryptography.X509Certificates;
using System.Text.Json;
using Microsoft.AspNetCore.Builder;
using Microsoft.AspNetCore.Hosting;
using Microsoft.AspNetCore.Http;
using Microsoft.AspNetCore.Server.Kestrel.Core;
using Microsoft.Extensions.Logging;

namespace CasSystem.Client.Tests;

/// <summary>A stand-in CAS server: real HTTP on loopback, and every token works exactly once.</summary>
internal sealed class StubCas : IAsyncDisposable
{
    public const string ClientId = "test-client";
    public const string ClientSecret = "test-client-secret";

    public sealed record Received(string Path, IHeaderDictionary Headers, string Body);

    private readonly ConcurrentDictionary<string, object> _unused = new();
    private readonly WebApplication _app;
    private (int Status, string Body)? _nextReply;
    private string? _nextLocation;

    public ConcurrentQueue<Received> Requests { get; } = new();
    public string Url => _app.Urls.Single();

    public CasConfig Config => new() { ServerUrl = Url, ClientId = ClientId, ClientSecret = ClientSecret };

    private StubCas(WebApplication app) => _app = app;

    /// <summary>Start the server; with a certificate, it speaks HTTPS.</summary>
    public static async Task<StubCas> StartAsync(X509Certificate2? certificate = null)
    {
        var builder = LoopbackApp();
        if (certificate != null)
            builder.WebHost.ConfigureKestrel(kestrel =>
                kestrel.Listen(IPAddress.Loopback, 0, listen => listen.UseHttps(certificate)));
        var app = builder.Build();
        var stub = new StubCas(app);
        app.Run(stub.HandleAsync);
        await app.StartAsync();
        return stub;
    }

    /// <summary>A web application on a free port of the loopback interface, without console output.</summary>
    public static WebApplicationBuilder LoopbackApp()
    {
        var builder = WebApplication.CreateSlimBuilder();
        builder.WebHost.UseUrls("http://127.0.0.1:0");
        builder.Logging.ClearProviders();
        return builder;
    }

    /// <summary>Create an unused token for the user "asha" with these roles.</summary>
    public string IssueToken(params string[] roles)
    {
        var token = $"eyJ0ZXN0IjoxfQ.{Guid.NewGuid():N}.{Guid.NewGuid():N}";
        _unused[token] = new { id = 7, username = "asha", email = "asha@example.test", roles };
        return token;
    }

    /// <summary>Answer the next validation with this reply instead of the normal one.</summary>
    public void ReplyOnce(int status, string body) => _nextReply = (status, body);

    /// <summary>Answer the next request with a redirect that also carries this body.</summary>
    public void RedirectOnce(int status, string location, string body)
    {
        ReplyOnce(status, body);
        _nextLocation = location;
    }

    public ValueTask DisposeAsync() => _app.DisposeAsync();

    private async Task HandleAsync(HttpContext context)
    {
        using var reader = new StreamReader(context.Request.Body);
        var body = await reader.ReadToEndAsync();
        Requests.Enqueue(new(context.Request.Path, new HeaderDictionary(context.Request.Headers.ToDictionary()), body));

        var (status, reply) = context.Request.Path.Value!.EndsWith("/api/logout") ? (200, "{\"success\":true}")
            : _nextReply ?? Validate(JsonDocument.Parse(body).RootElement);
        _nextReply = null;

        context.Response.StatusCode = status;
        if (_nextLocation != null) context.Response.Headers.Location = _nextLocation;
        _nextLocation = null;
        // The real server is a Laravel app and starts a session on these calls.
        context.Response.Headers.SetCookie = "laravel_session=set-by-cas; path=/; httponly";
        await context.Response.WriteAsync(reply);
    }

    private (int, string) Validate(JsonElement request)
    {
        var knownClient = request.GetProperty("client_id").GetString() == ClientId
            && request.GetProperty("client_secret").GetString() == ClientSecret;
        return knownClient && _unused.TryRemove(request.GetProperty("token").GetString()!, out var user)
            ? (200, JsonSerializer.Serialize(new { valid = true, user, expires_at = "2099-01-01 00:00:00" }))
            : (401, "{\"error\":\"Token has already been used\"}");
    }
}
