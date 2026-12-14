// scripts.js - JavaScript สำหรับเพิ่มความสามารถให้กับฟอร์ม

// ฟังก์ชันตรวจสอบสมาชิกสำรอง
function setupReserveMemberValidation() {
    // สมาชิกสำรอง = member_6 และ member_7
    for (let i = 6; i <= 7; i++) {
        const firstNameInput = document.querySelector(`input[name="member_${i}_first_name"]`);
        
        if (firstNameInput) {
            firstNameInput.addEventListener('input', function() {
                const memberSection = this.closest('.member-section');
                const allInputs = memberSection.querySelectorAll('input:not([type="file"])');
                
                if (this.value.trim()) {
                    // ถ้ากรอกชื่อแล้ว ให้เน้นว่าควรกรอกข้อมูลอื่นด้วย
                    allInputs.forEach(input => {
                        if (input !== this && !input.value.trim()) {
                            input.style.backgroundColor = '#fff3cd';
                        }
                    });
                } else {
                    // ถ้าลบชื่อออก ให้ลบการเน้นทั้งหมด
                    allInputs.forEach(input => {
                        input.style.backgroundColor = '';
                    });
                }
            });
        }
    }
}

// ฟังก์ชัน Accordion (มีไอคอน +/−)
function setupAccordion() {
    // เปิดหัวข้อแรกเป็นค่าเริ่มต้น
    const firstSection = document.querySelector('.accordion-section');
    if (firstSection) {
        firstSection.classList.add('active');
        const firstIcon = firstSection.querySelector('.accordion-icon');
        if (firstIcon) {
            firstIcon.textContent = '−';
        }
    }
    
    // ตั้งค่าไอคอนเริ่มต้นสำหรับทุก section
    const allSections = document.querySelectorAll('.accordion-section');
    allSections.forEach(section => {
        const icon = section.querySelector('.accordion-icon');
        if (icon && !section.classList.contains('active')) {
            icon.textContent = '+';
        }
    });
}

document.addEventListener('DOMContentLoaded', function() {
    // ฟังก์ชันแสดงชื่อไฟล์ที่เลือก (เช่น team_logo)
    function setupFileInputs() {
        const fileInputs = document.querySelectorAll('input[type="file"]');
        
        fileInputs.forEach(input => {
            input.addEventListener('change', function() {
                const label = this.nextElementSibling;
                if (this.files && this.files.length > 0) {
                    const fileName = this.files[0].name;
                    if (label) {
                        label.textContent = `✅ ${fileName}`;
                        label.style.background = '#27ae60';
                    }
                } else if (label) {
                    label.textContent = label.getAttribute('data-original-text') || 'เลือกไฟล์';
                    label.style.background = '#3498db';
                }
            });
            
            // เก็บข้อความเดิมของ label
            const label = input.nextElementSibling;
            if (label) {
                label.setAttribute('data-original-text', label.textContent);
            }
        });
    }
    
    // ฟังก์ชันตรวจสอบความถูกต้องของฟอร์ม (แจ้งเตือนแบบ alert รวม)
    function setupFormValidation() {
        const form = document.getElementById('registrationForm');
        
        if (form) {
            form.addEventListener('submit', function(e) {
                let isValid = true;
                let errorMessage = '';
                
                // ตรวจสอบอีเมลทีม
                const email = document.getElementById('team_email');
                if (email && !isValidEmail(email.value)) {
                    isValid = false;
                    errorMessage += 'รูปแบบอีเมลไม่ถูกต้อง\n';
                    highlightError(email);
                }
                
                // ตรวจสอบเบอร์โทรทีม
                const phone = document.getElementById('team_phone');
                if (phone && !isValidPhone(phone.value)) {
                    isValid = false;
                    errorMessage += 'เบอร์โทรต้องเป็นตัวเลข 9-11 หลัก\n';
                    highlightError(phone);
                }
                
                // ตรวจสอบชื่อทีม
                const teamName = document.getElementById('team_name');
                if (teamName && teamName.value.trim().length < 3) {
                    isValid = false;
                    errorMessage += 'ชื่อทีมต้องมีอย่างน้อย 3 ตัวอักษร\n';
                    highlightError(teamName);
                }
                
                // ตรวจสอบสมาชิกหลัก 5 คน
                let missingMembers = [];
                for (let i = 1; i <= 5; i++) {   // <-- เปลี่ยนเป็น 1..5
                    const firstName   = document.querySelector(`input[name="member_${i}_first_name"]`);
                    const lastName    = document.querySelector(`input[name="member_${i}_last_name"]`);
                    const age         = document.querySelector(`input[name="member_${i}_age"]`);
                    const memberPhone = document.querySelector(`input[name="member_${i}_phone"]`);
                    
                    let memberErrors = [];
                    
                    if (!firstName || !firstName.value.trim()) {
                        memberErrors.push('ชื่อ');
                        if (firstName) highlightError(firstName);
                    }
                    
                    if (!lastName || !lastName.value.trim()) {
                        memberErrors.push('สกุล');
                        if (lastName) highlightError(lastName);
                    }
                    
                    if (age && (age.value === '' || age.value < 10 || age.value > 30)) {
                        memberErrors.push('อายุ (10-30 ปี)');
                        highlightError(age);
                    }
                    
                    if (memberPhone && !isValidPhone(memberPhone.value)) {
                        memberErrors.push('เบอร์โทร');
                        highlightError(memberPhone);
                    }
                    
                    if (memberErrors.length > 0) {
                        missingMembers.push(`สมาชิกคนที่ ${i}: ${memberErrors.join(', ')}`);
                        isValid = false;
                    }
                }
                
                if (missingMembers.length > 0) {
                    errorMessage += missingMembers.join('\n') + '\n';
                }
                
                // ===== ตรวจสอบอาจารย์ที่ปรึกษา (โค้ช) -> "ไม่บังคับ"
                const advisorFirstName = document.querySelector('input[name="advisor_first_name"]');
                const advisorLastName  = document.querySelector('input[name="advisor_last_name"]');
                const advisorPhone     = document.querySelector('input[name="advisor_phone"]');
                
                const advFirstVal = advisorFirstName ? advisorFirstName.value.trim() : '';
                const advLastVal  = advisorLastName ? advisorLastName.value.trim() : '';
                const advPhoneVal = advisorPhone ? advisorPhone.value.trim() : '';
                
                let advisorErrors = [];
                
                // ถ้าไม่กรอกอะไรเลย -> ผ่าน (ไม่ต้องเป็นโค้ชก็ได้)
                const hasAnyAdvisor = !!(advFirstVal || advLastVal || advPhoneVal);
                
                if (hasAnyAdvisor) {
                    // ถ้าเริ่มกรอก ต้องครบทุกช่อง + เบอร์ถูกต้อง
                    if (!advFirstVal) {
                        advisorErrors.push('ชื่อโค้ช');
                        if (advisorFirstName) highlightError(advisorFirstName);
                    }
                    if (!advLastVal) {
                        advisorErrors.push('สกุลโค้ช');
                        if (advisorLastName) highlightError(advisorLastName);
                    }
                    if (!advPhoneVal) {
                        advisorErrors.push('เบอร์โทรโค้ช');
                        if (advisorPhone) highlightError(advisorPhone);
                    } else if (!isValidPhone(advPhoneVal)) {
                        advisorErrors.push('รูปแบบเบอร์โทรโค้ชไม่ถูกต้อง');
                        if (advisorPhone) highlightError(advisorPhone);
                    }
                }
                
                if (advisorErrors.length > 0) {
                    isValid = false;
                    errorMessage += 'โค้ช: ' + advisorErrors.join(', ') + '\n';
                }
                // ===== จบส่วนโค้ช =====
                
                if (!isValid) {
                    e.preventDefault();
                    alert('กรุณาแก้ไขข้อผิดพลาดต่อไปนี้:\n\n' + errorMessage);
                    return false;
                }

                // *** ไม่มี "กำลังลงทะเบียน..." แล้ว ***
            });
        }
    }
    
    // ฟังก์ชันตรวจสอบอีเมล
    function isValidEmail(email) {
        const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        return emailRegex.test(email);
    }
    
    // ฟังก์ชันตรวจสอบเบอร์โทร
    function isValidPhone(phone) {
        const phoneRegex = /^[0-9]{9,11}$/;
        return phoneRegex.test(phone);
    }
    
    // ฟังก์ชันเน้นช่องที่ผิดพลาด
    function highlightError(element) {
        element.style.borderColor = '#e74c3c';
        element.style.boxShadow = '0 0 10px rgba(231, 76, 60, 0.3)';
        
        // ลบการเน้นหลังจาก 3 วินาที
        setTimeout(() => {
            element.style.borderColor = '#e0e0e0';
            element.style.boxShadow = 'none';
        }, 3000);
    }
    
    // ฟังก์ชันเพิ่มแอนิเมชันให้ฟอร์ม
    function addFormAnimations() {
        const sections = document.querySelectorAll('.form-section');
        
        sections.forEach((section, index) => {
            section.style.opacity = '0';
            section.style.transform = 'translateY(20px)';
            section.style.transition = 'all 0.5s ease';
            
            setTimeout(() => {
                section.style.opacity = '1';
                section.style.transform = 'translateY(0)';
            }, index * 100);
        });
    }
    
    // ฟังก์ชันสำหรับ smooth scroll
    function setupSmoothScroll() {
        const links = document.querySelectorAll('a[href^="#"]');
        
        links.forEach(link => {
            link.addEventListener('click', function(e) {
                e.preventDefault();
                
                const targetId = this.getAttribute('href').substring(1);
                const targetElement = document.getElementById(targetId);
                
                if (targetElement) {
                    targetElement.scrollIntoView({
                        behavior: 'smooth',
                        block: 'start'
                    });
                }
            });
        });
    }
    
    // เรียกใช้ฟังก์ชันทั้งหมด
    setupAccordion();
    setupFileInputs();
    setupFormValidation();
    addFormAnimations();
    setupSmoothScroll();
    setupReserveMemberValidation();
    
    // *** ไม่มี hideLoading แล้ว ***
});

// ฟังก์ชัน Toggle Accordion (ใช้นอก DOMContentLoaded)
function toggleAccordion(sectionId) {
    const content = document.getElementById(sectionId);
    if (!content) return;
    
    const section = content.closest('.accordion-section');
    const icon = section.querySelector('.accordion-icon');
    
    // ปิดทุก section อื่น
    const allSections = document.querySelectorAll('.accordion-section');
    allSections.forEach(sec => {
        if (sec !== section && sec.classList.contains('active')) {
            sec.classList.remove('active');
            const otherIcon = sec.querySelector('.accordion-icon');
            if (otherIcon) {
                otherIcon.textContent = '+';
            }
        }
    });
    
    // Toggle section ปัจจุบัน
    section.classList.toggle('active');
    
    if (section.classList.contains('active')) {
        if (icon) icon.textContent = '−';
        // เพิ่ม smooth scroll ไปยัง section ที่เปิด
        setTimeout(() => {
            section.scrollIntoView({ 
                behavior: 'smooth', 
                block: 'start' 
            });
        }, 100);
    } else {
        if (icon) icon.textContent = '+';
    }
}

// ฟังก์ชันเพิ่มเติมสำหรับการจัดการภาพ (ถ้าจะใช้ preview ก็ยังใช้ได้)
function previewImage(input, previewId) {
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        
        reader.onload = function(e) {
            const preview = document.getElementById(previewId);
            if (preview) {
                preview.src = e.target.result;
                preview.style.display = 'block';
            }
        };
        
        reader.readAsDataURL(input.files[0]);
    }
}

// ฟังก์ชันตรวจสอบขนาดไฟล์
function validateFileSize(input, maxSizeMB = 5) {
    if (input.files && input.files[0]) {
        const fileSize = input.files[0].size / 1024 / 1024; // แปลงเป็น MB
        
        if (fileSize > maxSizeMB) {
            alert(`ไฟล์มีขนาดใหญ่เกินไป (${fileSize.toFixed(2)} MB)\nกรุณาเลือกไฟล์ที่มีขนาดไม่เกิน ${maxSizeMB} MB`);
            input.value = '';
            return false;
        }
    }
    return true;
}
