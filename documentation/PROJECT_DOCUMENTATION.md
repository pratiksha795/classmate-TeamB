# ClassMate – Coaching Class Management System (`classmate_final`)

## 1. Project Overview
- **Final Integrated Folder**: `C:\xampp\htdocs\classmate_final`
- **Database**: `classmate_final_db` (`database/database.sql`)
- **Architecture**: Unified Team A (Academic: `modules/*`) + Team B (Staff, Fees, Expenses, Payroll & Financial Reports: `admin/*`, `fee_collection/*`, `expenses/*`) sharing one authentication engine (`config/auth.php`), database connection (`config/db.php` & `config/database.php`), layout (`includes/header.php`, `includes/sidebar.php`, `includes/footer.php`), and theme (`assets/css/style.css`, `assets/js/app.js`).
- **Design Theme**:
  - Primary Color: `#0F9D91`
  - Dark Teal Sidebar: `#123B3A`
  - Light Background: `#F4FAF9`
  - Cards & Forms: `#FFFFFF`
  - Text: `#333333`
  - Font: `Poppins`

---

## 2. Complete Team B Module Checklist (All 28 Task Pairs)

| # | Team B Task Pair | Status | Implemented File(s) |
|---|---|---|---|
| 1 | Folder setup and database connection; Layout | **Completed** | `config/database.php`, `config/db.php`, `includes/header.php`, `includes/sidebar.php`, `includes/footer.php`, `assets/css/style.css`, `assets/js/app.js` |
| 2 | Login page; Roles and sessions | **Completed** | `login.php`, `logout.php`, `config/auth.php`, `includes/access.php` |
| 3 | Staff table and Teaching Staff form; Office Staff form | **Completed** | `admin/teaching_staff.php`, `admin/office_staff.php`, `includes/staff_form_handler.php` |
| 4 | Support Staff form (Cleaner, Security, etc.); Staff List and Edit | **Completed** | `admin/support_staff.php`, `admin/staff_list.php`, `admin/edit_staff.php` |
| 5 | Designations; Staff Search and Status | **Completed** | `admin/designations.php`, `admin/staff_list.php` |
| 6 | Fee Structure per Course; Edit Structure | **Completed** | `admin/course_fees.php` |
| 7 | Fee Collection Form; Payment Modes | **Completed** | `fee_collection/fee_collection.php` |
| 8 | Manual Receipt Number and Duplicate Check; Printable Receipt | **Completed** | `fee_collection/fee_collection.php`, `fee_collection/receipt.php` |
| 9 | Receipt List and Search; Installments | **Completed** | `fee_collection/receipt_list.php`, `fee_collection/installment_form.php` |
| 10 | Pending Fees List; Dues Follow-up | **Completed** | `fee_collection/pending_fees.php`, `fee_collection/dues_followup.php` |
| 11 | Expense Categories; Add Expense | **Completed** | `expenses/expense_categories.php`, `expenses/add_expense.php` |
| 12 | Expense List and Filter; Edit and Delete | **Completed** | `expenses/expense_list.php`, `expenses/edit_expense.php` |
| 13 | Staff Attendance Form; Monthly View | **Completed** | `admin/attendance.php`, `admin/monthly_attendance.php` |
| 14 | Salary Setup; Deductions | **Completed** | `admin/salary_setup.php`, `admin/deduction.php` |
| 15 | Salary Calculation; Salary Slip | **Completed** | `admin/salary_calculation.php`, `admin/salary_slip.php` |
| 16 | Salary Payment Record; Salary Report | **Completed** | `admin/salary_payment_record.php`, `admin/salary_report.php` |
| 17 | Collection Report; Expense Report | **Completed** | `admin/collection_report.php`, `expenses/expense_report.php` |
| 18 | Profit/Loss Report; Dashboard | **Completed** | `admin/profit_loss_report.php`, `dashboard.php` |
| 19 | Date Filters; Export and Print | **Completed** | All report & list pages (`export=csv` + `@media print`) |
| 20 | Input Validation; SQL Injection Checks | **Completed** | Prepared statements, CSRF tokens, `e()` XSS escaping, date/numeric/regex validation |
| 21 | Mid-point Review; Fixes | **Completed** | Unified Team A + Team B review and compatibility bridges |
| 22 | UI Polish; Responsive Design | **Completed** | `assets/css/style.css`, `dashboard.php` KPI grid & mobile drawer |
| 23 | Sample Data Entry; Code Cleanup | **Completed** | `database/database.sql` (`classmate_final_db`) |
| 24 | Internal Review; Fix Review Points | **Completed** | Fixed KPI grid stacking, `input[type="month"]` height, select alignment, and SVG branding |
| 25 | Bug Fixing; Retest | **Completed** | All 49 pages + 9 CSV exports verified |
| 26 | Close Feature Gaps; Validation Recheck | **Completed** | All modules verified end-to-end |
| 27 | Documentation Draft; Screenshots | **Completed** | `documentation/PROJECT_DOCUMENTATION.md` & `documentation/screenshots/*.png` |
| 28 | Buffer; Buffer | **Completed** | Final UI polish and verification complete |

---

## 3. XAMPP Running Instructions
1. Start **Apache** and **MySQL** in the **XAMPP Control Panel**.
2. Database `classmate_final_db` is already loaded in MySQL (for a fresh setup, import `C:\xampp\htdocs\classmate_final\database\database.sql` via phpMyAdmin).
3. Open `http://localhost/classmate_final/login.php` in your browser.
4. Sign in using any of the 6 role accounts:
   - **Administrator**: `admin@gmail.com` / `Admin123`
   - **Accountant**: `accountant@classmate.com` / `Account123`
   - **Staff Manager**: `staffmanager@classmate.com` / `Staff123`
   - **Academic Staff**: `academic@classmate.edu` / `Staff@123`
   - **Teacher**: `amit.shah@classmate.edu` / `Teacher@123`
   - **Support Staff**: `support@classmate.edu` / `Support@123`
