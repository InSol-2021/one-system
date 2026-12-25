using System.Net;
using System.Security.Cryptography;
using System.Security.Cryptography.X509Certificates;
using Xunit;

namespace CasSystem.Client.Tests;

/// <summary>A CAS server with a certificate for 127.0.0.1 that no authority has signed.</summary>
public sealed class CertificateTests
{
    private static X509Certificate2 SelfSigned()
    {
        using var key = ECDsa.Create(ECCurve.NamedCurves.nistP256);
        var request = new CertificateRequest("CN=stub", key, HashAlgorithmName.SHA256);
        var names = new SubjectAlternativeNameBuilder();
        names.AddIpAddress(IPAddress.Loopback);
        request.CertificateExtensions.Add(names.Build());
        using var certificate = request.CreateSelfSigned(DateTimeOffset.UtcNow.AddDays(-1), DateTimeOffset.UtcNow.AddDays(1));
        // Windows and macOS can use the key only after this round trip.
        return new X509Certificate2(certificate.Export(X509ContentType.Pfx));
    }

    [Fact]
    public async Task An_untrusted_certificate_is_refused_even_with_VerifySsl_false()
    {
        using var certificate = SelfSigned();
        await using var cas = await StubCas.StartAsync(certificate);
        var config = cas.Config;
        config.VerifySsl = false;
        Assert.Null(await new CasClient(config).ValidateTokenAsync(cas.IssueToken()));
        Assert.Empty(cas.Requests);

        // A client that trusts this certificate reaches the server.
        using var trusting = new HttpClient(new HttpClientHandler
        {
            ServerCertificateCustomValidationCallback = (_, presented, _, _) => presented!.Thumbprint == certificate.Thumbprint,
        });
        await trusting.PostAsync(cas.Url + "/api/logout", null);
        Assert.Single(cas.Requests);
    }
}
