# Security Policy

eQual is an independent open-source framework maintained by its community. We welcome responsible security research and contributions that improve the security of the project.

## Supported Versions

| Version          | Security support |
| ---------------- | ---------------- |
| 2.0 and later    | Supported        |
| Earlier than 2.0 | Not supported    |

Security fixes are made available through maintained releases. Users are encouraged to keep their installations up to date.

## Reporting Security Vulnerabilities

### Private Vulnerability Reporting

If you discover a vulnerability that could compromise the confidentiality, integrity or availability of an eQual installation, please use GitHub's [Private Vulnerability Reporting](https://github.com/equalframework/equal/security/advisories/new?utm_source=chatgpt.com) feature.

Alternatively, navigate to the repository's **Security > Advisories > Report a vulnerability** page.

Do not disclose potentially exploitable vulnerabilities through public issues, pull requests or other public channels before coordinating with the maintainers.

If in doubt, please report privately.

### Minor Security Issues

Minor security-related bugs, hardening suggestions and issues whose public disclosure does not expose users to a material security risk may be reported through [GitHub Issues](https://github.com/equalframework/equal/issues?utm_source=chatgpt.com), using the `security` label.

The maintainers may request that a discussion be continued privately if the potential impact warrants it.

### Report Requirements

Please provide a separate report for each distinct vulnerability and reference related findings where relevant.

Each report should include:

- A concise title and a detailed technical description of the vulnerability.
- The affected eQual versions, branches and commit hashes, where known.
- The affected source files, relevant lines, functions or endpoints.
- The applicable [CWE identifier](https://cwe.mitre.org/data/index.html).
- Reproducible steps, including the test environment, configuration, prerequisites, required privileges and expected versus observed behavior.
- A minimal proof of concept or supporting evidence, where appropriate.
- The actual and potential security impact, distinguishing demonstrated findings from assumptions.
- Suggested remediation and, optionally, a proposed patch or regression test.

Please check existing issues and security advisories for known or duplicate findings.

A proposed CVSS score and vector are welcome but are not mandatory.

## Responsible Security Research

Conduct testing only on systems you own or for which you have explicit authorization. Local, isolated installations are preferred.

Do not access, modify or disclose third-party data, disrupt services, or retain sensitive information beyond what is necessary to demonstrate the finding. Remove credentials, tokens and personal data from shared evidence.

Reporting a vulnerability does not constitute authorization to test third-party deployments of eQual framework.

## Coordinated Disclosure

We ask reporters to work with the maintainers to coordinate disclosure and protect affected users.

The maintainers will review reports, assess their validity, scope and severity, identify affected versions, and determine the appropriate remediation and disclosure process.

For privately reported vulnerabilities, the parties should agree on a reasonable disclosure timeline. As a general guideline, we aim to coordinate disclosure within 90 days of receipt of an actionable report, preferably once a fixed release or effective mitigation is available.

This is a coordination target, not a guaranteed remediation deadline. Any necessary adjustment should be discussed in good faith.

Until the agreed disclosure date, please keep non-public vulnerability details, proof-of-concept material and related discussions confidential.

Where appropriate, the maintainers will publish a GitHub Security Advisory documenting the vulnerability, affected and fixed versions, available mitigations and relevant references.

## Security Issue Tracking

eQual uses its own security issue identifiers, following the convention `EQ-SEC-YYYY-NNN`, where:

- `YYYY` is the year of registration.
- `NNN` is a sequential number within that year.


These identifiers are assigned by the maintainers and remain stable throughout the lifecycle of a security issue, independently of any CVE or GHSA identifier.

They provide a consistent reference across:

- Security reports and related discussions.
- GitHub Issues and Security Advisories.
- Pull requests and commit messages.
- Security patches and regression tests.
- Affected and fixed versions.
- Release notes and changelogs.

Any associated CVE or GHSA identifiers are cross-referenced when available.

The assignment of an eQual security identifier does not imply that a CVE identifier has been or will be assigned.

References to confidential security issues must comply with the coordinated disclosure policy.

## CVE Identifiers

Not every security-related issue requires a CVE identifier.

The eQual maintainers assess each confirmed vulnerability against applicable CVE criteria and coordinate any CVE request, normally through GitHub Security Advisories.

Final assignment is subject to the applicable CVE Numbering Authority (CNA) rules.

Please coordinate with the maintainers before independently requesting a CVE identifier for an eQual vulnerability, and disclose any existing CVE identifier or pending request to avoid duplicate assignments.

## Attribution and Contributions

We distinguish between the discovery of a vulnerability and a contribution to the project's source code.

- **Discovery credit:** Researchers who responsibly report a confirmed vulnerability may be credited for their discovery in the corresponding public security advisory, with their consent.
- **Code contribution credit:** Recognition as a contributor for security fixes is reserved for individuals who submit corrective code through a pull request that is accepted and merged into the project.

Reporters are encouraged to contribute patches and regression tests.

For confidential vulnerabilities, coordinate the submission of a fix with the maintainers through the private advisory process rather than opening a public pull request prematurely.

## Bug Bounty

eQual does not operate a bug bounty program. Submission of a security report does not imply any entitlement to financial compensation.

Thank you for helping improve the security of eQual !