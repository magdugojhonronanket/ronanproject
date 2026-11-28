# HatidFile: Expiring File Sharing

**Developer:** Jhon Ronan Ket Magdugo (BSIT-3C) · **Users:** Uploader, Admin  
**Final pull request deadline:** Friday, December 4

---

## Problem statement

TCC offices send sensitive files like grade sheets and payroll through public drive links that stay open forever and
get forwarded to people who shouldn't see them.

## General objective

To develop a file sharing tool where every link expires.

## Core modules (deliver all of them)

- Login for each role (Uploader, Admin), with pages and API checks per role
- **Users: full CRUD (admin only). The admin creates, views, edits, deactivates and deletes Uploader accounts; every user can change their own name and password**
- Files (upload): full CRUD
- Share links (expiry date, download limit, optional password): full CRUD
- Downloads: full CRUD
- Key feature: a link stops working after its expiry date or download limit, files are served only through PHP after these checks, and each download is logged
- Search or filter on the main list, with pagination once records pass 20

**Main CRUD resources (minimum):** Users, Files, Share links, Downloads  
**Key feature beyond CRUD:** (same as above)

## Who can do what

| Action | Uploader | Admin |
| --- | --- | --- |
| Log in | Yes | Yes |
| Create, edit, deactivate, delete users | No | Yes |
| Edit own name and password | Yes | Yes |
| Upload, edit, delete files | Own files only | View all, delete any |
| Create, edit, delete share links | Own links only | Disable any link |
| View download logs | Own files' logs only | All logs |
| Set maximum file size | No | Yes |

Deactivated users cannot log in, and their share links stop working.

## Sample accounts (sample data only, in `database.sql`)

| Role | Email | Password |
| --- | --- | --- |
| Admin | admin@hatidfile.test | *(set in your demo; stored hashed)* |
| Uploader | uploader1@hatidfile.test | *(set in your demo; stored hashed)* |
| Uploader | uploader2@hatidfile.test | *(set in your demo; stored hashed)* |

Passwords are stored with `password_hash()` in `database.sql`. Plain passwords are never in the code.
## Who can do what

Uploaders manage only their own files and links and see their own download logs. The admin sets the maximum file size
and can disable any link.

---

## Requirements for every IT304 system

| Area | Requirement |
| --- | --- |
| Stack | React (Vite) frontend + PHP API in `api/` + MySQL in `database.sql`, on the IT304 template |
| Login and roles | Login with hashed passwords; every PHP endpoint checks the user's role on the server |
| CRUD | Full create, read, update, delete on at least 3 resources |
| Key feature | The feature above works and is enforced in PHP, not only in React |
| Security | Prepared statements only (`?` placeholders), no passwords in the code |
| Data | `database.sql` creates all tables and sample data, and can be imported twice. Your live site is public: sample data only |
| Design | Works on a phone and a laptop |
| Workflow | Work on `dev`; every release goes through a pull request to `main` |

## How to build it: **P**roblems **R**equire **D**ata, **A**PIs, **F**rontends, **T**ests

| Step | Do this | By |
| --- | --- | --- |
| 1. Problem | List the pain points above and what your system must guarantee | Nov 11 |
| 2. Requirements | Write your roles, resources and rules (who can do what) in your README | Nov 11 |
| 3. Database | `database.sql`: one table per resource, foreign keys, sample data | Nov 18 |
| 4. API | `api/*.php`: login, roles, CRUD, the key feature | Nov 25 |
| 5. Frontend | React pages, one per task, phone-friendly | Nov 25 |
| 6. Test and deploy | Try to break each rule, build, push to `dev`, open a pull request | Dec 4 |

## How you'll be graded (100 points)

Graded on your **live site**, released from `main`, against this file. Full rubric: ask your instructor for the IT304 Final Project Rubric.

| Criterion | Points |
| --- | --- |
| Core modules: every module above works | 25 |
| Key feature: works and is enforced in PHP | 20 |
| Login and roles: hashed passwords, roles checked in PHP | 15 |
| Database: `database.sql` with tables, foreign keys, sample data | 10 |
| Security: prepared statements, no secrets in the code | 10 |
| Design: usable on a phone and a laptop | 10 |
| Workflow: steady commits, pull request by Dec 4 | 10 |

AI tools are allowed, but you must be able to explain any part of your code during the demo.
