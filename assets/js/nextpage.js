function appPath(path) { return (document.querySelector('meta[name="app-base"]')?.content || '') + path; }
function studentPage(){
    window.location.href = appPath("/student/student_login.php");
}

function employeePage(){
    window.location.href = appPath("/employee/employee_login.php");
}

function applyPetition(){
    window.location.href = appPath("/student/student_apply.php");
}

function myPetition(){
    window.location.href = appPath("/student/student_myPetition.php");
}

function paymentAssessment(){
    window.location.href = appPath("/student/student_payment.php");
}

function studentDashboard(){
    window.location.href = appPath("/student/student_dashboard.php");
}

function adminLogin(){
    window.location.href = appPath("/employee/employee_login.php");
}

function adminDashboard(){
    window.location.href = appPath("/superadmin/admin.php");
}

function adminPmanagement(){
    window.location.href = appPath("/superadmin/admin_petition_management.php");
}

function adminUmanagement(){
    window.location.href = appPath("/superadmin/management.php?section=users");
}

function adminSmanagement(){
    window.location.href = appPath("/superadmin/management.php?section=subjects");
}

function adminCurriculum(){
    window.location.href = appPath("/superadmin/curriculum_management.php");
}

function adminManagement(section = 'users'){
    window.location.href = appPath("/superadmin/management.php?section=" + encodeURIComponent(section));
}

function adminWorkflow(){
    window.location.href = appPath("/superadmin/admin_workflow.php");
}

function adminReports(){
    window.location.href = appPath("/superadmin/admin_report.php");
}

function adminLogs(){
    window.location.href = appPath("/superadmin/admin_logs.php");
}

function adminSettings(){
    window.location.href = appPath("/superadmin/settings.php");
}

function adminApproved(){
    window.location.href = appPath("/superadmin/approved_petitions.php");
}

function adminPending(){
    window.location.href = appPath("/superadmin/pending_petitions.php");
}

function departDashboard(){
    window.location.href = appPath("/department_head/departHead_dashboard.php");
}

function departGroups(){
    window.location.href = appPath("/department_head/departHead_petition_groups.php");
}

function departIntructors(){
    window.location.href = appPath("/department_head/departHead_instructors.php");
}

function departSubjects(){
    window.location.href = appPath("/department_head/departHead_subjects.php");
}

function departStudents(){
    window.location.href = appPath("/department_head/departHead_students.php");
}

function departReports(){
    window.location.href = appPath("/department_head/departHead_reports.php");
}

function adminRejected(){
    window.location.href = appPath("/superadmin/rejected_petitions.php");
}

function accountingDashboard(){
    window.location.href = appPath("/accounting/accounting_dashboard.php");
}

function accountingAssessments(){
    window.location.href = appPath("/accounting/accounting_assessments.php");
}

function accountingPayment(){
    window.location.href = appPath("/accounting/accounting_payment.php");
}

function accountingInstructorRates(){
    window.location.href = appPath("/accounting/accounting_dashboard.php#instructor-rates");
}

function paosDocuments(){
    window.location.href = appPath("/paos_documents.php");
}
