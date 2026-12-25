using System.Net;
using System.Net.Http.Headers;
using Microsoft.AspNetCore.Builder;
using Microsoft.AspNetCore.Http;
using Microsoft.AspNetCore.WebUtilities;
using Microsoft.Extensions.DependencyInjection;
using Microsoft.Extensions.FileProviders;
using Xunit;

namespace CasSystem.Client.Tests;

/// <summary>Runs the middleware in a real ASP.NET Core application and talks to it over HTTP.</summary>
public sealed class CasAuthMiddlewareTests : IAsyncLifetime
{
    private readonly List<IAsyncDisposable> _running = [];
    private readonly DirectoryInfo _files = Directory.CreateTempSubdirectory();
    private StubCas _cas = null!;

    public async Task InitializeAsync() => _running.Add(_cas = await StubCas.StartAsync());

    public async Task DisposeAsync()
    {
        foreach (var app in _running) await app.DisposeAsync();
        _files.Delete(recursive: true);
    }

    /// <param name="protect">Adds the middleware; without it, the middleware runs with its default settings.</param>
    private async Task<string> StartAppAsync(Action<WebApplication>? protect = null, CasConfig? config = null)
    {
        var builder = StubCas.LoopbackApp();
        builder.Services.AddCasClient(config ?? _cas.Config);
        builder.Services.AddDistributedMemoryCache();
        builder.Services.AddSession();
        var app = builder.Build();
        app.UseSession();
        if (protect is null) app.UseMiddleware<CasAuthMiddleware>();
        else protect(app);
        app.UseStaticFiles(new StaticFileOptions { FileProvider = new PhysicalFileProvider(_files.FullName) });
        app.MapGet("/visit", (HttpContext http) => http.Session.SetString("planted", "by someone else"));
        app.MapGet("/store", (HttpContext http, string value) => http.Session.SetString("cas_user", value));
        app.MapGet("/callback", async (HttpContext http, CasClient cas, string token) =>
        {
            if (await cas.ValidateTokenAsync(token) is null) return Results.Unauthorized();
            http.Session.Clear();
            http.Session.SetString("cas_user", "{\"username\":\"asha\"}");
            return Results.Redirect("/dashboard");
        });
        app.MapGet("/dashboard", (HttpContext http) => string.Join(',', http.Session.Keys));
        app.MapGet("/reports", () => "report");
        await app.StartAsync();
        _running.Add(app);
        return app.Urls.Single();
    }

    private static HttpClient Browser(string url) =>
        new(new HttpClientHandler { AllowAutoRedirect = false }) { BaseAddress = new Uri(url) };

    private static Task<HttpResponseMessage> GetWithBearer(HttpClient browser, string token)
    {
        var request = new HttpRequestMessage(HttpMethod.Get, "/dashboard");
        request.Headers.Authorization = new AuthenticationHeaderValue("Bearer", token);
        return browser.SendAsync(request);
    }

    [Fact]
    public async Task A_token_used_at_the_callback_cannot_be_replayed()
    {
        var url = await StartAppAsync();
        var token = _cas.IssueToken();
        var (victim, attacker) = (Browser(url), Browser(url));
        Assert.Equal(HttpStatusCode.Redirect, (await victim.GetAsync($"/callback?token={token}")).StatusCode);
        Assert.Equal(HttpStatusCode.OK, (await victim.GetAsync("/dashboard")).StatusCode);

        Assert.Equal(HttpStatusCode.Unauthorized, (await attacker.GetAsync($"/callback?token={token}")).StatusCode);
        Assert.Equal(HttpStatusCode.Redirect, (await GetWithBearer(attacker, token)).StatusCode);
        Assert.Equal(HttpStatusCode.Redirect, (await attacker.GetAsync("/dashboard")).StatusCode);
    }

    [Fact]
    public async Task A_bearer_token_signs_in_once_and_the_session_takes_over()
    {
        var url = await StartAppAsync();
        var token = _cas.IssueToken();
        var browser = Browser(url);
        Assert.Equal(HttpStatusCode.OK, (await GetWithBearer(browser, token)).StatusCode);
        Assert.Equal(HttpStatusCode.OK, (await browser.GetAsync("/dashboard")).StatusCode);
        Assert.Equal(HttpStatusCode.Redirect, (await GetWithBearer(Browser(url), token)).StatusCode);
    }

    [Fact]
    public async Task The_cache_option_accepts_the_same_bearer_token_again()
    {
        var config = _cas.Config;
        config.TokenCacheTtlSeconds = 60;
        var url = await StartAppAsync(config: config);
        var token = _cas.IssueToken();
        for (var call = 0; call < 3; call++)
            Assert.Equal(HttpStatusCode.OK, (await GetWithBearer(Browser(url), token)).StatusCode);
        Assert.Single(_cas.Requests);
    }

    [Fact]
    public async Task A_bearer_login_starts_from_an_empty_session()
    {
        var browser = Browser(await StartAppAsync());
        await browser.GetAsync("/visit");
        var response = await GetWithBearer(browser, _cas.IssueToken());
        Assert.Equal("cas_user", await response.Content.ReadAsStringAsync());
    }

    [Theory]
    [InlineData("/dashboard/a&return_url=https://evil.example", "/dashboard/a&return_url=https://evil.example")]
    [InlineData("/dashboard/a%23b%3Fc%20d", "/dashboard/a#b?c d")]
    [InlineData("/dashboard/caf%C3%A9", "/dashboard/café")]
    [InlineData("//evil.example/x", "/")]
    [InlineData("/%5Cevil.example", "/")]
    [InlineData("/%09/evil.example", "/")]
    [InlineData("/a%0D%0ASet-Cookie:x=y", "/")]
    public async Task The_return_url_is_encoded_and_stays_on_this_site(string requested, string expected)
    {
        var url = await StartAppAsync(app => app.UseCasAuth(["/"]));
        var response = await Browser(url).GetAsync(new Uri(url + requested));
        Assert.Equal(HttpStatusCode.Redirect, response.StatusCode);
        var location = new Uri(new Uri(url), response.Headers.Location!); // resolved as a browser does
        Assert.Equal("/auth/login", location.AbsolutePath);
        var query = Assert.Single(QueryHelpers.ParseQuery(location.Query));
        Assert.Equal("return_url", query.Key);
        Assert.Equal(expected, Assert.Single(query.Value));
    }

    [Fact]
    public async Task Json_requests_get_401()
    {
        var browser = Browser(await StartAppAsync());
        browser.DefaultRequestHeaders.Add("Accept", "application/json");
        var response = await browser.GetAsync("/dashboard");
        Assert.Equal(HttpStatusCode.Unauthorized, response.StatusCode);
        Assert.Equal("{\"error\":\"Authentication required\"}", await response.Content.ReadAsStringAsync());
    }

    private static async Task<(HttpStatusCode Status, string Location)> Get(string url, string path)
    {
        var response = await Browser(url).GetAsync(new Uri(url + path));
        return (response.StatusCode, response.Headers.Location?.ToString() ?? "");
    }

    [Theory]
    [InlineData("/dashboard")]
    [InlineData("/DashBoard")]
    [InlineData("/admin")]
    [InlineData("/ADMIN/users")]
    public async Task Without_settings_dashboard_and_admin_are_protected(string path)
    {
        var url = await StartAppAsync();
        Assert.Equal((HttpStatusCode.Redirect, "/auth/login?return_url=" + Uri.EscapeDataString(path)), await Get(url, path));
        Assert.Equal((HttpStatusCode.OK, ""), await Get(url, "/reports"));
    }

    [Fact]
    public async Task UseCasAuth_takes_paths_login_address_and_roles()
    {
        var url = await StartAppAsync(app =>
        {
            app.UseCasAuth(["/reports"], loginUrl: "/sign-in");
            app.UseCasAuth(["/dashboard"], requiredRoles: ["admin"]);
        });
        Assert.Equal((HttpStatusCode.Redirect, "/sign-in?return_url=%2Freports"), await Get(url, "/reports"));
        Assert.Equal((HttpStatusCode.Redirect, "/auth/login?return_url=%2Fdashboard"), await Get(url, "/dashboard"));
        Assert.Equal(HttpStatusCode.Forbidden, (await GetWithBearer(Browser(url), _cas.IssueToken("reader"))).StatusCode);
        Assert.Equal(HttpStatusCode.OK, (await GetWithBearer(Browser(url), _cas.IssueToken("admin"))).StatusCode);
    }

    [Fact]
    public async Task A_list_of_paths_can_be_the_only_argument_of_UseMiddleware()
    {
        var one = await StartAppAsync(app => app.UseMiddleware<CasAuthMiddleware>(new[] { "/reports" }));
        Assert.Equal((HttpStatusCode.Redirect, "/auth/login?return_url=%2Freports"), await Get(one, "/reports"));
        Assert.Equal((HttpStatusCode.OK, ""), await Get(one, "/dashboard"));

        var two = await StartAppAsync(app => app.UseMiddleware<CasAuthMiddleware>(new[] { "/reports", "/dashboard" }));
        Assert.Equal((HttpStatusCode.Redirect, "/auth/login?return_url=%2Freports"), await Get(two, "/reports"));
        Assert.Equal((HttpStatusCode.Redirect, "/auth/login?return_url=%2Fdashboard"), await Get(two, "/dashboard"));
    }

    [Theory]
    [InlineData("/admin/report.txt")]
    [InlineData("//admin/report.txt")]
    [InlineData("///Admin//report.txt")]
    [InlineData("//admin/")]
    [InlineData("/%5Cadmin/report.txt")]
    [InlineData("/public/..%5Cadmin%5Creport.txt")]
    [InlineData("/.%5C/admin/report.txt")]
    public async Task Other_spellings_of_a_protected_file_are_protected_too(string path)
    {
        File.WriteAllText(Path.Combine(_files.CreateSubdirectory("admin").FullName, "report.txt"), "secret");
        File.WriteAllText(Path.Combine(_files.CreateSubdirectory("public").FullName, "admin.txt"), "open");
        var url = await StartAppAsync(app => app.UseCasAuth(["/admin/"]));
        var (status, location) = await Get(url, path);
        Assert.Equal(HttpStatusCode.Redirect, status);
        Assert.StartsWith("/auth/login?return_url=", location);
        Assert.Equal((HttpStatusCode.OK, ""), await Get(url, "/public/admin.txt"));
    }

    [Fact]
    public async Task A_backslash_does_not_lead_out_of_a_protected_path()
    {
        var url = await StartAppAsync();
        Assert.Equal((HttpStatusCode.Redirect, @"/auth/login?return_url=%2Fdashboard%2F..%5Creports"),
            await Get(url, "/dashboard/..%5Creports"));
    }

    [Theory]
    [InlineData("asha")]
    [InlineData("{\"username\":")]
    [InlineData("[]")]
    [InlineData("null")]
    public async Task A_value_in_the_session_that_is_not_a_user_counts_as_signed_out(string stored)
    {
        var url = await StartAppAsync();
        var browser = Browser(url);
        await browser.GetAsync("/store?value=" + Uri.EscapeDataString(stored));
        var response = await browser.GetAsync("/dashboard");
        Assert.Equal(HttpStatusCode.Redirect, response.StatusCode);
        Assert.Equal(HttpStatusCode.OK, (await GetWithBearer(browser, _cas.IssueToken())).StatusCode);
    }

    [Fact]
    public async Task Roles_are_checked()
    {
        var url = await StartAppAsync(app =>
            app.UseMiddleware<CasAuthMiddleware>(new[] { "/dashboard" }, "/auth/login", new[] { "admin" }));
        Assert.Equal(HttpStatusCode.OK, (await GetWithBearer(Browser(url), _cas.IssueToken("admin"))).StatusCode);
        Assert.Equal(HttpStatusCode.Forbidden, (await GetWithBearer(Browser(url), _cas.IssueToken("reader"))).StatusCode);
    }
}
