<?xml version="1.0" encoding="UTF-8"?>
<xsl:stylesheet version="2.0"
    xmlns:xsl="http://www.w3.org/1999/XSL/Transform"
    xmlns:s="http://www.sitemaps.org/schemas/sitemap/0.9"
    xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">

<xsl:output method="html" indent="yes" encoding="UTF-8"/>

<xsl:template match="/">
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"/>
    <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
    <title>DearMenu – Sitemap</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            background: #f8fafc; color: #1e293b; line-height: 1.6;
        }
        .container { max-width: 1000px; margin: 0 auto; padding: 2rem 1.5rem; }
        header { text-align: center; margin-bottom: 2.5rem; padding-bottom: 1.5rem; border-bottom: 2px solid #e2e8f0; }
        header h1 { font-size: 1.75rem; font-weight: 800; color: #0f172a; letter-spacing: -0.025em; }
        header p { color: #64748b; font-size: 0.9rem; margin-top: 0.5rem; }
        .stats { display: flex; gap: 1rem; justify-content: center; margin-top: 1rem; flex-wrap: wrap; }
        .stat { background: white; border: 1px solid #e2e8f0; border-radius: 0.75rem; padding: 0.75rem 1.25rem; text-align: center; }
        .stat-num { font-size: 1.5rem; font-weight: 800; color: #722F37; }
        .stat-label { font-size: 0.75rem; color: #94a3b8; text-transform: uppercase; letter-spacing: 0.05em; }
        table { width: 100%; border-collapse: collapse; background: white; border-radius: 0.75rem; overflow: hidden; box-shadow: 0 1px 3px rgba(0,0,0,0.06); }
        thead { background: #0f172a; }
        th { padding: 0.875rem 1rem; text-align: left; font-size: 0.75rem; font-weight: 600; color: #94a3b8; text-transform: uppercase; letter-spacing: 0.05em; }
        td { padding: 0.75rem 1rem; border-bottom: 1px solid #f1f5f9; font-size: 0.875rem; vertical-align: middle; }
        tr:last-child td { border-bottom: none; }
        tr:hover td { background: #f8fafc; }
        a { color: #722F37; text-decoration: none; font-weight: 500; }
        a:hover { text-decoration: underline; }
        .badge { display: inline-block; padding: 0.15rem 0.5rem; border-radius: 9999px; font-size: 0.7rem; font-weight: 600; }
        .badge-high { background: #dcfce7; color: #166534; }
        .badge-med { background: #fef9c3; color: #854d0e; }
        .badge-low { background: #f1f5f9; color: #64748b; }
        .img-count { color: #94a3b8; font-size: 0.8rem; }
        footer { text-align: center; margin-top: 2rem; padding-top: 1.5rem; border-top: 1px solid #e2e8f0; color: #94a3b8; font-size: 0.8rem; }
        @media (max-width: 640px) {
            .container { padding: 1rem; }
            th, td { padding: 0.5rem; font-size: 0.8rem; }
            .stats { gap: 0.5rem; }
        }
    </style>
</head>
<body>
<div class="container">
    <header>
        <h1>DearMenu – Sitemap</h1>
        <p>XML Sitemap for search engines – <xsl:value-of select="count(s:urlset/s:url)"/> pages indexed</p>
        <div class="stats">
            <div class="stat">
                <div class="stat-num"><xsl:value-of select="count(s:urlset/s:url)"/></div>
                <div class="stat-label">Total Pages</div>
            </div>
            <div class="stat">
                <div class="stat-num"><xsl:value-of select="count(s:urlset/s:url[image:image])"/></div>
                <div class="stat-label">With Images</div>
            </div>
            <div class="stat">
                <div class="stat-num"><xsl:value-of select="count(s:urlset/s:url/image:image)"/></div>
                <div class="stat-label">Total Images</div>
            </div>
        </div>
    </header>

    <table>
        <thead>
            <tr>
                <th>#</th>
                <th>URL</th>
                <th>Last Modified</th>
                <th>Change Freq</th>
                <th>Priority</th>
                <th>Images</th>
            </tr>
        </thead>
        <tbody>
            <xsl:for-each select="s:urlset/s:url">
            <tr>
                <td><xsl:value-of select="position()"/></td>
                <td><a href="{s:loc}"><xsl:value-of select="s:loc"/></a></td>
                <td><xsl:value-of select="s:lastmod"/></td>
                <td>
                    <xsl:choose>
                        <xsl:when test="s:changefreq='daily'"><span class="badge badge-high">daily</span></xsl:when>
                        <xsl:when test="s:changefreq='weekly'"><span class="badge badge-med">weekly</span></xsl:when>
                        <xsl:otherwise><span class="badge badge-low"><xsl:value-of select="s:changefreq"/></span></xsl:otherwise>
                    </xsl:choose>
                </td>
                <td><strong><xsl:value-of select="s:priority"/></strong></td>
                <td class="img-count">
                    <xsl:choose>
                        <xsl:when test="count(image:image) &gt; 0">
                            <xsl:value-of select="count(image:image)"/> img(s)
                        </xsl:when>
                        <xsl:otherwise>—</xsl:otherwise>
                    </xsl:choose>
                </td>
            </tr>
            </xsl:for-each>
        </tbody>
    </table>

    <footer>
        Generated by DearMenu · <xsl:value-of select="current-date()"/>
    </footer>
</div>
</body>
</html>
</xsl:template>
</xsl:stylesheet>
