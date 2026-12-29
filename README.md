<div align="center">

# 🏛️ AHG Extensions for AtoM - framework

**Extending Access to Memory for Modern Archives**

[![AtoM Version](https://img.shields.io/badge/AtoM-2.9--2.10-blue.svg)](https://www.accesstomemory.org/)
[![PHP Version](https://img.shields.io/badge/PHP-8.1%2B-purple.svg)](https://php.net/)
[![License](https://img.shields.io/badge/License-AGPL--3.0--or--later-green.svg)](LICENSE)
[![Plugins](https://img.shields.io/badge/Plugins-121-orange.svg)](#-available-extensions)
[![Bootstrap](https://img.shields.io/badge/Bootstrap-5.3-7952b3.svg)](https://getbootstrap.com/)
[![Laravel](https://img.shields.io/badge/Laravel-Query%20Builder-red.svg)](https://laravel.com/)

**The most comprehensive extension suite for AtoM archival software**

[Installation](#-installation) • [Feature Comparison](#-feature-comparison) • [Extensions](#-available-extensions) • [Compliance](#-compliance-support) • [Documentation](#-documentation)

---

**Built by [The Archive And Heritage Digital Commons Group](https://theahg.co.za)**

</div>

---

## 🎯 What is AtoM?

**AtoM (Access to Memory)** is an open-source, web-based archival description application developed by Artefactual Systems. It's trusted by national archives, universities, and cultural institutions worldwide.

---

## 📊 Feature Comparison

### Base AtoM Features (Native)

| Feature | Description | Status |
|---------|-------------|:------:|
| **Archival Description** | | |
| ISAD(G) Templates | International Standard Archival Description | ✅ |
| RAD Templates | Rules for Archival Description (Canadian) | ✅ |
| DACS Templates | Describing Archives: A Content Standard (US) | ✅ |
| Dublin Core Templates | Simple metadata standard | ✅ |
| MODS Templates | Metadata Object Description Schema | ✅ |
| Multi-level Descriptions | Fonds → Series → Files → Items | ✅ |
| Hierarchical Browse | Tree-view navigation | ✅ |
| | | |
| **Authority Records** | | |
| ISAAR(CPF) | Corporate bodies, Persons, Families | ✅ |
| Actor Relations | Relationships between authorities | ✅ |
| Maintenance History | Track changes to authorities | ✅ |
| | | |
| **Archival Institutions** | | |
| ISDIAH | Repository descriptions | ✅ |
| Contact Information | Address, phone, email, hours | ✅ |
| Holdings Statistics | Collection counts | ✅ |
| | | |
| **Functions** | | |
| ISDF | Functions/activities descriptions | ✅ |
| Function Relations | Link functions to records | ✅ |
| | | |
| **Access Points** | | |
| Subject Terms | Controlled vocabulary subjects | ✅ |
| Place Terms | Geographic access points | ✅ |
| Name Access Points | Link to authority records | ✅ |
| Genre Terms | Material types | ✅ |
| | | |
| **Digital Objects** | | |
| File Upload | Images, PDFs, audio, video | ✅ |
| Thumbnail Generation | Automatic derivatives | ✅ |
| Compound Objects | Multi-page documents | ✅ |
| External Links | URI references | ✅ |
| | | |
| **Import/Export** | | |
| CSV Import | Bulk data loading | ✅ |
| EAD 2002 Import/Export | Encoded Archival Description | ✅ |
| EAD3 Export | Latest EAD version | ✅ |
| Dublin Core Export | Simple XML | ✅ |
| MODS Export | Library metadata | ✅ |
| SKOS Export | Taxonomy terms | ✅ |
| Clipboard Export | Select and export | ✅ |
| | | |
| **Search & Discovery** | | |
| Elasticsearch | Full-text search | ✅ |
| Faceted Search | Filter by repository, date, subject | ✅ |
| Advanced Search | Boolean operators | ✅ |
| Browse by Repository | Institution grouping | ✅ |
| | | |
| **User Management** | | |
| User Accounts | Login/registration | ✅ |
| User Groups | Role-based permissions | ✅ |
| LDAP Integration | Enterprise authentication | ✅ |
| Two-Factor Auth | OTP security | ✅ |
| | | |
| **Administration** | | |
| Taxonomy Management | Edit controlled vocabularies | ✅ |
| Static Pages | Custom content pages | ✅ |
| Theming | Customize appearance | ✅ |
| Multi-language | Interface translation | ✅ |
| OAI-PMH | Harvesting protocol | ✅ |
| Accessions | Acquisition records | ✅ |
| Deaccessions | Disposal records | ✅ |
| Physical Storage | Location tracking | ✅ |
| Jobs | Background processing | ✅ |

---

### AHG Extensions for AtoM Adds

| Feature | Base AtoM | + Extensions |
|---------|:---------:|:------------:|
| **User Interface** | | |
| Modern Bootstrap 5 UI | ❌ | ✅ |
| Responsive Mobile Design | Partial | ✅ Full |
| Dark Mode Support | ❌ | ✅ |
| Drag-and-Drop Landing Pages | ❌ | ✅ |
| Display Profile System | ❌ | ✅ |
| | | |
| **Architecture** | | |
| Laravel Query Builder | ❌ | ✅ |
| Extension Manager CLI | ❌ | ✅ |
| Database-driven Plugin System | ❌ | ✅ |
| PHP 8.3 Optimized | Partial | ✅ Full |
| | | |
| **Security & Compliance** | | |
| Security Classification (5 levels) | ❌ | ✅ |
| GDPR Compliance Tools | ❌ | ✅ |
| POPIA Compliance Tools | ❌ | ✅ |
| CCPA Compliance Tools | ❌ | ✅ |
| PIPEDA Compliance Tools | ❌ | ✅ |
| LGPD Compliance Tools | ❌ | ✅ |
| PAIA Request Management | ❌ | ✅ |
| DSAR Management | ❌ | ✅ |
| Data Breach Register | ❌ | ✅ |
| Consent Management | ❌ | ✅ |
| Comprehensive Audit Trail | ❌ | ✅ |
| | | |
| **GLAM Sector Support** | | |
| Archives (ISAD/EAD) | ✅ | ✅ Enhanced |
| Libraries (RDA/MARC) | Partial | ✅ Full |
| Museums (Collections Procedures) | ❌ | ✅ |
| Museums (CCO) | ❌ | ✅ |
| Galleries (CCO/CDWA) | ❌ | ✅ |
| Digital Asset Management | ❌ | ✅ |
| Unified GLAM Browse | ❌ | ✅ |
| | | |
| **Heritage & Finance** | | |
| GRAP 103 Heritage Accounting | ❌ | ✅ |
| IPSAS 17 (International) | ❌ | ✅ |
| FRS 102 (UK) | ❌ | ✅ |
| GASB 34 (USA) | ❌ | ✅ |
| FASAB (USA Federal) | ❌ | ✅ |
| AASB 116 (Australia) | ❌ | ✅ |
| PSAB/PS 3150 (Canada) | ❌ | ✅ |
| Asset Valuation & Depreciation | ❌ | ✅ |
| Insurance Management | ❌ | ✅ |
| 10 Accounting Standards | ❌ | ✅ |
| | | |
| **Research & Access** | | |
| Research Portal | ❌ | ✅ |
| Researcher Workspace | ❌ | ✅ |
| Reading Room Booking | ❌ | ✅ |
| Access Request Workflow | ❌ | ✅ |
| Embargo Management | ❌ | ✅ |
| | | |
| **Collection Management** | | |
| Donor Agreement Tracking | ❌ | ✅ |
| Donor Reminders | ❌ | ✅ |
| Condition Assessment | ❌ | ✅ |
| Conservation Tracking | ❌ | ✅ |
| Condition Annotator | ❌ | ✅ |
| Provenance Research | ❌ | ✅ |
| Vendor/Supplier Management | ❌ | ✅ |
| | | |
| **Advanced Features** | | |
| IIIF Deep Zoom Viewer | ❌ | ✅ |
| 3D Model Viewer | ❌ | ✅ |
| 3D Thumbnail Generation | ❌ | ✅ |
| Records in Contexts (RiC) | ❌ | ✅ |
| Graph Visualization | ❌ | ✅ |
| AI Entity Extraction (NER) | ❌ | ✅ |
| Automated Backups | ❌ | ✅ |
| TIFF to PDF/A Merge | ❌ | ✅ |
| Metadata Extraction (EXIF/IPTC/XMP) | ❌ | ✅ |

---

### Why Both Together?

**AtoM** = Rock-solid archival foundation trusted by national archives, universities, and cultural institutions worldwide.

**AHG Extensions for AtoM** = Enterprise features, multi-sector support, regulatory compliance, modern UI, and AI capabilities.

---

## 📊 Architecture
```
┌─────────────────────────────────────────────────────────────────┐
│                     AtoM 2.10 BASE (Symfony 1.x)                │
├─────────────────────────────────────────────────────────────────┤
│  LAYER 1: atom-framework (REQUIRED)                             │
│  ├── Laravel Query Builder (Illuminate\Database)                │
│  ├── Extension Manager CLI                                      │
│  ├── Base Repository/Service Classes                            │
│  └── Helper Utilities                                           │
├─────────────────────────────────────────────────────────────────┤
│  LAYER 2: atom-ahg-plugins                                      │
│  ├── ahgThemeB5Plugin (Required - Locked)                       │
│  ├── ahgSecurityClearancePlugin (Required - Locked)             │
│  └── [Optional Plugins...]                                      │
├─────────────────────────────────────────────────────────────────┤
│  Optional: the AHG AI gateway, used by ahgAIPlugin for NER,     │
│  summaries, translation and OCR                                 │
└─────────────────────────────────────────────────────────────────┘
```

---

## ⚡ Installation

> ### Base AtoM is not modified
>
> `bin/install` leaves every base AtoM file as upstream ships it: nothing under `apps/`,
> `lib/`, `vendor/` or `config/` is touched, and the plugins load through AtoM's own
> `plugins` setting. Where base AtoM has a fault, the fix is made in a plugin or in this
> framework.
>
> `atom-framework/patches/` still holds older replacement copies of some base files, which
> are applied only with the optional `--with-base-patches` flag. Do not use it: an AtoM
> upgrade silently discards those copies, and re-applying them after an upgrade can revert
> upstream fixes. The background is in
> [issue #274](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/issues/274).
> Take a backup of your AtoM tree and database before installing.

### Prerequisites

| Component | Minimum | Recommended |
|-----------|---------|-------------|
| **AtoM** | 2.9 | 2.10.2 |
| **PHP** | 8.1 | 8.3 (Ubuntu's own packages; AtoM 2.10 does not run on 8.5) |
| **MySQL** | 8.0 | 8.0+ |
| **Elasticsearch** | 6.8 | 7.10 (ES 8.x not supported by AtoM 2.10) |
| **OS** | Ubuntu 22.04 | Ubuntu 24.04 LTS |

AtoM 2.8 is not supported: it is the last release on PHP 7.4, and the framework is built on
Laravel 10, which needs PHP 8.1 or later. `php8.3-gd` is also required and is missing from
AtoM's documented package list.

Also required: **Composer 2.x** (resolves the framework's 16 PHP dependencies),
and **ImageMagick + `php8.3-imagick`**, which base AtoM needs to generate
digital-object derivatives.

JavaScript and CSS libraries are vendored and committed, so there is no npm step
at deploy time and nothing is fetched from a CDN at runtime - the interface works
without outbound internet. Node.js 18+ is only needed to rebuild the theme bundle.

Optional per-feature tools (Tesseract, ClamAV, Siegfried, Aspell, Argos Translate,
Cantaloupe) are listed in **[INSTALLATION.md](INSTALLATION.md#third-party-dependencies)**.
Each degrades gracefully when absent.

### Quick Start
```bash
# Download and run installer
curl -fsSL https://raw.githubusercontent.com/ArchiveHeritageGroup/atom-framework/main/bin/ahg-installer.sh -o ahg-installer.sh
chmod +x ahg-installer.sh
sudo ./ahg-installer.sh
```

📖 **[See INSTALLATION.md for all installation options →](INSTALLATION.md)**

---

## 📦 Available Extensions

This repository holds no plugins. The 121 plugins (one generated runtime, one core, 107
that depend on other AHG plugins and 12 independent ones) live in
[atom-ahg-plugins](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins#plugin-catalogue),
which lists each one with its tables, its dependencies and what it does. Every plugin can be
installed or left out on its own, except the core and the generated runtime.

---

## 🌍 Compliance Support

### Privacy Regulations

| Jurisdiction | Regulation | Status |
|--------------|------------|--------|
| 🇿🇦 South Africa | POPIA, PAIA, NARSSA | ✅ Full |
| 🇪🇺 European Union | GDPR | ✅ Full |
| 🇺🇸 California | CCPA | ✅ Full |
| 🇨🇦 Canada | PIPEDA | ✅ Full |
| 🇧🇷 Brazil | LGPD | ✅ Full |
| 🇳🇬 Nigeria | NDPA | ✅ Full |
| 🇰🇪 Kenya | DPA | ✅ Full |

### Heritage Accounting Standards

| Standard | Region |
|----------|--------|
| **GRAP 103** | South Africa |
| **IPSAS 17** | International |
| **FRS 102** | United Kingdom |
| **FASAB** | USA Federal |
| **GASB 34** | USA State/Local |
| **AASB 116** | Australia |
| **PSAB/PS 3150** | Canada |
| **NZ PBE IPSAS 17** | New Zealand |
| **mGAAP** | Germany |
| **Custom** | Configurable |

---

## 🔧 CLI Reference
```bash
# Extension Management
php bin/atom extension:discover          # List available
php bin/atom extension:enable <name>     # Enable
php bin/atom extension:disable <name>    # Disable

# Framework
php bin/atom framework:version           # Version
php bin/atom list                        # Every command
```

---

## 🗺️ Release lines

| Line | Branch | Takes |
|------|--------|-------|
| Stable 2.19.x | `main` | Defect, security, hardening and conformance fixes only |
| Next 3.0.0 | `atom-framework-3` | New work, released with plugins 4.0.0 and catalogue 1.14.0 at the end of March 2027 |

Every fix made on `main` is merged forward into `atom-framework-3`. The roadmap and its
progress are in the plugins repository:
[docs/roadmap-next.md](https://github.com/ArchiveHeritageGroup/atom-ahg-plugins/blob/atom-plugins-4/docs/roadmap-next.md).

---

## 📖 Documentation

| Document | Description |
|----------|-------------|
| **[INSTALLATION.md](INSTALLATION.md)** | Complete installation guide |
| [User guides](https://github.com/ArchiveHeritageGroup/atom-extensions-catalog/tree/main/docs) | User and technical manuals, in the catalogue repository |
| [Releases](https://github.com/ArchiveHeritageGroup/atom-framework/releases) | Version history |

---

## 🏢 About

Developed by **The Archive And Heritage Digital Commons Group**

| | |
|---|---|
| 🌐 Website | [theahg.co.za](https://theahg.co.za) |
| 📧 Email | [info@theahg.co.za](mailto:info@theahg.co.za) |
| 🐙 GitHub | [ArchiveHeritageGroup](https://github.com/ArchiveHeritageGroup) |
| 📦 Releases | [Download](https://github.com/ArchiveHeritageGroup/atom-framework/releases) |

---

## 📄 License

AGPL-3.0-or-later - see [LICENSE](LICENSE) for details.

---

<div align="center">

**Made with ❤️ for the archival community**

[![Powered by AtoM](https://img.shields.io/badge/Powered%20by-AtoM-blue.svg)](https://www.accesstomemory.org/)
[![by TAHDCG](https://img.shields.io/badge/by-TAHDCG-green.svg)](https://theahg.co.za)

</div>
