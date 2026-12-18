<!--
  - SPDX-FileCopyrightText: 2024 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.5.0] - 2026-12-18

### Added

- Log SCIM server changes and syncs to the admin audit log. #233

### Changed

- Bump maximum supported Nextcloud version to 36. #239
- Update npm packages. #182 #183 #189 #190 #195 #199 #201 #203 #205 #211 #215 #217 #218 #221 #224 #226 #228 #231 #235 #236 #237
- Update GitHub Actions workflows. #187 #200 #212 #214 #227
- Update composer dependencies. #213 #216 #234

## [1.4.0] - 2026-07-15

### Changed

- Bump maximum supported Nextcloud version to 35. #181
- Update npm packages. #158 #159 #160 #162 #165 #168 #169 #171 #172 #176 #178
- Update GitHub Actions workflows. #161 #170 #180
- Update composer dependencies. #166

## [1.3.0] - 2026-04-13

### Changed

- Bump maximum supported Nextcloud version to 34. #155
- Update npm packages. #144 #145 #146 #148 #151 #153 #154 #156
- Update GitHub Actions workflows. #152

## [1.2.1] - 2026-03-04

### Fixed

- Add missing PHP dependencies for packaged app. #142

### Changed

- Update npm packages. #129 #131 #133 #135 #136 #140
- Update GitHub Actions workflows. #128 #139
- Update composer dependencies. #130

## [1.2.0] - 2026-01-29

### Added

- Parse user display name, add name parts as sub-attributes. #119

### Fixed

- Temporarily remove extraneous name sub-attributes. #125
- Enable retrieval of user's server ID by username. #121
- Generate unique temporary email addresses per user. #120
- Handle missing config attributes in responses. #118

### Changed

- Migrate to Vue 3. #115
- Update npm packages. #114 #117 #122 #123
- Update GitHub Actions workflows. #113 #116
- Update composer dependencies. #112 #124

## [1.1.0] - 2025-11-28

### Added

- Support for SCIM servers without bulk operations enabled. #109

### Fixed

- Parameter name for new server verification requests. #108

## [1.0.6] - 2025-11-21

### Fixed

- Server sync failure due to missing server properties. #95
- Incorrect JSON for bulk sync group member operations. #102
- Use saved API key when verifying existing server. #105

### Changed

- Update npm packages. #82 #83 #84 #85 #91 #92 #96 #98 #100 #104 #106
- Update GitHub Actions workflows. #86 #94 #99 #103
- Bump maximum supported Nextcloud version to 33. #102

## [1.0.5] - 2025-07-02

### Changed

- Switch to outlined icons. #78
- Update npm packages. #72 #73 #74 #77
- Update GitHub Actions workflows. #79
- Update php-cs-fixer dependencies. #75

## [1.0.4] - 2025-05-21

### Fixed

- Composer scripts for app store publish workflow. #71

## [1.0.3] - 2025-05-21

### Added

- REUSE compliance. #37

### Changed

- Update npm packages. #31 #32 #34 #35 #53 #55 #58 #61 #62 #67 #69
- Update Psalm CI tests. #59
- Update GitHub Actions workflows. #43 #63
- Update Dependabot. #60 #64

### Removed

- OpenAPI specification and extractor. #66

## [1.0.2] - 2025-01-31

### Fixed

- App description. #28

## [1.0.1] - 2025-01-29

### Fixed

- App store publish workflow. #25

## [1.0.0] - 2025-01-29

### Added

- Initial app release.

[Unreleased]: https://github.com/nextcloud/scim_client/compare/v1.5.0...HEAD
[1.5.0]: https://github.com/nextcloud/scim_client/compare/v1.4.0...v1.5.0
[1.4.0]: https://github.com/nextcloud/scim_client/compare/v1.3.0...v1.4.0
[1.3.0]: https://github.com/nextcloud/scim_client/compare/v1.2.1...v1.3.0
[1.2.1]: https://github.com/nextcloud/scim_client/compare/v1.2.0...v1.2.1
[1.2.0]: https://github.com/nextcloud/scim_client/compare/v1.1.0...v1.2.0
[1.1.0]: https://github.com/nextcloud/scim_client/compare/v1.0.6...v1.1.0
[1.0.6]: https://github.com/nextcloud/scim_client/compare/v1.0.5...v1.0.6
[1.0.5]: https://github.com/nextcloud/scim_client/compare/v1.0.4...v1.0.5
[1.0.4]: https://github.com/nextcloud/scim_client/compare/v1.0.3...v1.0.4
[1.0.3]: https://github.com/nextcloud/scim_client/compare/v1.0.2...v1.0.3
[1.0.2]: https://github.com/nextcloud/scim_client/compare/v1.0.1...v1.0.2
[1.0.1]: https://github.com/nextcloud/scim_client/compare/v1.0.0...v1.0.1
[1.0.0]: https://github.com/nextcloud/scim_client/releases/tag/v1.0.0
