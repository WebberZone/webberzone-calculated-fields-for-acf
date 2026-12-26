---
title: WebberZone Calculated Fields for ACF
description: "Calculate Advanced Custom Fields values with formulas: maths, logic, text, dates, repeaters and related posts."
permalink: /
---

<div class="hero">
  <img src="{{ '/assets/icon.svg' | relative_url }}" alt="" width="72" height="72" class="hero-icon">
  <div class="eyebrow">Free &middot; Open Source &middot; No Account</div>
  <h1><em>Formulas</em> for your ACF fields</h1>
  <p class="lead">Add a formula to any Advanced Custom Fields field and its value is calculated when you save, with a preview as you type.</p>
  <div class="hero-ctas">
    <a href="#installation" class="btn-primary">Installation</a>
    <a href="https://github.com/WebberZone/webberzone-calculated-fields-for-acf/releases/latest" target="_blank" class="btn-outline">Download Latest Release</a>
    <a href="https://github.com/WebberZone/webberzone-calculated-fields-for-acf" target="_blank" class="btn-outline">View on GitHub</a>
  </div>
</div>

<div class="home-section" style="padding-top:0;">
  <div class="eyebrow">Overview</div>
  <h2 class="section-title" style="margin-bottom:8px;">What it does</h2>
  <p style="color:var(--wz-warm-grey); max-width:64ch;">Write <code>quantity * price</code> or <code>sum(items.amount)</code> in the Formula setting of a field.</p>
  <div class="feature-grid">
    <div class="feature-card">
      <h3>Over 150 functions</h3>
      <p>Maths, logic, lists, text, dates and money. <a href="{{ '/formulas/' | relative_url }}">Read the reference</a>.</p>
    </div>
    <div class="feature-card">
      <h3>Repeaters and related posts</h3>
      <p>Total a repeater column, or a field across related posts.</p>
    </div>
    <div class="feature-card">
      <h3>A screen under the ACF menu</h3>
      <p>Search the functions, try a formula with sample values and check your site without changing anything.</p>
    </div>
  </div>

  <img class="screenshot" src="{{ '/site-assets/img/screenshot-formula-field.png' | relative_url }}" alt="Quantity 3, price 24.5 and tax 13 percent, with the read-only Total field calculated as 83.06" width="912" height="140">
  <p style="color:var(--wz-warm-grey); text-align:center; margin-top:16px;">The Total field uses <code>round(quantity * price * (1 + tax / 100), 2)</code>.</p>
</div>

<div class="home-section" style="padding-top:0;">
  <div class="eyebrow">Moving over</div>
  <h2 class="section-title" style="margin-bottom:8px;">From Calculated Fields for ACF</h2>
  <p style="color:var(--wz-warm-grey); max-width:64ch;">Your formulas and stored values stay as they are. The plugin stands by while the old one is active, so you can use <strong>Check my site</strong> first. The <a href="https://github.com/WebberZone/webberzone-calculated-fields-for-acf/blob/master/readme.txt">readme</a> lists the differences.</p>
</div>

<div class="home-section" id="installation" style="padding-top:0;">
  <div class="eyebrow">Get started</div>
  <h2 class="section-title" style="margin-bottom:8px;">Installation</h2>

  <ol class="step-list">
    <li>
      <h3>Install the plugin</h3>
      <p>Upload the release zip through the WordPress Plugins screen.</p>
    </li>
    <li>
      <h3>Activate it</h3>
      <p>Requires Advanced Custom Fields or ACF PRO 6.4 or newer.</p>
    </li>
    <li>
      <h3>Add a formula</h3>
      <p>Edit an ACF field and fill in its Formula setting.</p>
    </li>
  </ol>
</div>

<div class="home-section" style="padding-top:0;">
  <div class="eyebrow">Requirements</div>
  <h2 class="section-title" style="margin-bottom:8px;">What you need</h2>
  <p style="color:var(--wz-warm-grey); max-width:64ch;">WordPress 6.6+, PHP 7.4+, and ACF 6.4+. See the <a href="https://github.com/WebberZone/webberzone-calculated-fields-for-acf/releases" target="_blank">releases</a> page for the changelog.</p>
</div>
