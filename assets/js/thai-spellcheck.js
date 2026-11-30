/**
 * thai-spellcheck.js
 * ระบบตรวจสอบคำผิดและแนะนำคำสะกดภาษาไทย สำหรับระบบขออนุญาตใช้รถยนต์
 * คณะวิทยาการจัดการ มหาวิทยาลัยนราธิวาสราชนครินทร์ (PNU FMS)
 */

(function (window) {
    'use strict';

    // คลังคำผิดและคำถูกต้องที่พบบ่อยในเอกสารราชการ การศึกษา และสถานที่ท้องถิ่น
    const THAI_SPELL_RULES = [
        // ==========================================
        // 1. คำผิดยอดนิยมในเอกสารราชการและสำนักงาน
        // ==========================================
        { wrong: 'อนุญาติ', correct: 'อนุญาต', desc: 'อนุญาต (ไม่มีสระอิ)' },
        { wrong: 'สังเกตุ', correct: 'สังเกต', desc: 'สังเกต (ไม่มีสระอิ)' },
        { wrong: 'กฏหมาย', correct: 'กฎหมาย', desc: 'กฎหมาย (ใช้ ฎ ชฎา)' },
        { wrong: 'กฏเกณฑ์', correct: 'กฎเกณฑ์', desc: 'กฎเกณฑ์ (ใช้ ฎ ชฎา)' },
        { wrong: 'กฏระเบียบ', correct: 'กฎระเบียบ', desc: 'กฎระเบียบ (ใช้ ฎ ชฎา)' },
        { wrong: 'กฏกระทรวง', correct: 'กฎกระทรวง', desc: 'กฎกระทรวง (ใช้ ฎ ชฎา)' },
        { wrong: 'ปรากฎ', correct: 'ปรากฏ', desc: 'ปรากฏ (ใช้ ฏ ปฏัก)' },
        { wrong: 'มงกุฏ', correct: 'มงกุฎ', desc: 'มงกุฎ (ใช้ ฎ ชฎา)' },
        { wrong: 'ลายเซ็นต์', correct: 'ลายเซ็น', desc: 'ลายเซ็น (ไม่มีตัวการันต์)' },
        { wrong: 'เซ็นต์ชื่อ', correct: 'เซ็นชื่อ', desc: 'เซ็นชื่อ (ไม่มีตัวการันต์)' },
        { wrong: 'เซ็นต์', correct: 'เซ็น', desc: 'เซ็น (ไม่มีตัวการันต์ ยกเว้น เซนต์/เปอร์เซ็นต์)' },
        { wrong: 'ประสพการณ์', correct: 'ประสบการณ์', desc: 'ประสบการณ์ (ใช้ ภ สัมเภา)' },
        { wrong: 'ประสพความสำเร็จ', correct: 'ประสบความสำเร็จ', desc: 'ประสบ (ใช้ บ ใบไม้)' },
        { wrong: 'โอกาศ', correct: 'โอกาส', desc: 'โอกาส (ใช้ ส เสือ)' },
        { wrong: 'ผูกพันธ์', correct: 'ผูกพัน', desc: 'ผูกพัน (ไม่มี ธ์ การันต์)' },
        { wrong: 'สัมพันธ์ภาพ', correct: 'สัมพันธภาพ', desc: 'สัมพันธภาพ (ไม่มีไม้หันอากาศบน พ)' },
        { wrong: 'ปฎิบัติ', correct: 'ปฏิบัติ', desc: 'ปฏิบัติ (ใช้ ฏ ปฏัก)' },
        { wrong: 'ปฎิบัติงาน', correct: 'ปฏิบัติงาน', desc: 'ปฏิบัติงาน (ใช้ ฏ ปฏัก)' },
        { wrong: 'ปฎิบัติการ', correct: 'ปฏิบัติการ', desc: 'ปฏิบัติการ (ใช้ ฏ ปฏัก)' },
        { wrong: 'ปฎิทิน', correct: 'ปฏิทิน', desc: 'ปฏิทิน (ใช้ ฏ ปฏัก)' },
        { wrong: 'สัมนา', correct: 'สัมมนา', desc: 'สัมมนา (ใช้ ม ม้า 2 ตัว)' },
        { wrong: 'สัมนาวิชาการ', correct: 'สัมมนาวิชาการ', desc: 'สัมมนาวิชาการ' },
        { wrong: 'กระทันหัน', correct: 'กะทันหัน', desc: 'กะทันหัน (ไม่มี ร ควบกล้ำ)' },
        { wrong: 'รังเกียรติ', correct: 'รังเกียจ', desc: 'รังเกียจ (ใช้ จ จาน)' },
        { wrong: 'ลายลักษณ์อักษร', correct: 'ลายลักษณ์อักษร', desc: 'ลายลักษณ์อักษร' },
        { wrong: 'ลายลักษณอักษร', correct: 'ลายลักษณ์อักษร', desc: 'ลายลักษณ์อักษร' },
        { wrong: 'ลายลักอักษร', correct: 'ลายลักษณ์อักษร', desc: 'ลายลักษณ์อักษร' },
        { wrong: 'ราชกาล', correct: 'ราชการ', desc: 'ราชการ (ใช้ ร เรือ)' },
        { wrong: 'ภาระกิจ', correct: 'ภารกิจ', desc: 'ภารกิจ (ไม่มีสระอะ)' },
        { wrong: 'ภารกิต', correct: 'ภารกิจ', desc: 'ภารกิจ (ใช้ จ จาน)' },
        { wrong: 'วัตถุประสง', correct: 'วัตถุประสงค์', desc: 'วัตถุประสงค์ (มี ค์ การันต์)' },
        { wrong: 'วัตถุประสงฆ์', correct: 'วัตถุประสงค์', desc: 'วัตถุประสงค์ (ใช้ ค์ การันต์)' },
        { wrong: 'วัตถุประสพ', correct: 'วัตถุประสงค์', desc: 'วัตถุประสงค์' },
        { wrong: 'ยานพาหน่ะ', correct: 'ยานพาหนะ', desc: 'ยานพาหนะ (ไม่มีสระอะหลัง น)' },
        { wrong: 'ยานพหนะ', correct: 'ยานพาหนะ', desc: 'ยานพาหนะ (มีสระอา)' },
        { wrong: 'พาหน่ะ', correct: 'พาหนะ', desc: 'พาหนะ (ไม่มีสระอะหลัง น)' },
        { wrong: 'งบประมาน', correct: 'งบประมาณ', desc: 'งบประมาณ (ใช้ ณ เณร)' },
        { wrong: 'อนุมัต', correct: 'อนุมัติ', desc: 'อนุมัติ (มีสระอิ)' },
        { wrong: 'อนุบัติ', correct: 'อนุมัติ', desc: 'อนุมัติ (ใช้ ม ม้า)' },
        { wrong: 'ลงนามน์', correct: 'ลงนาม', desc: 'ลงนาม (ไม่มี น์ การันต์)' },
        { wrong: 'ประสานงาร', correct: 'ประสานงาน', desc: 'ประสานงาน (ใช้ น หนู)' },
        { wrong: 'กำหนดกาล', correct: 'กำหนดการ', desc: 'กำหนดการ (ใช้ ร เรือ)' },
        { wrong: 'มรรยาท', correct: 'มารยาท', desc: 'มารยาท' },
        { wrong: 'พันธะกิจ', correct: 'พันธกิจ', desc: 'พันธกิจ (ไม่มีสระอะ)' },
        { wrong: 'กลยุทธ', correct: 'กลยุทธ์', desc: 'กลยุทธ์ (มี ธ์ การันต์)' },
        { wrong: 'อัธยาศัย', correct: 'อัธยาศัย', desc: 'อัธยาศัย' },
        { wrong: 'บันยาย', correct: 'บรรยาย', desc: 'บรรยาย (ใช้ รร หัน)' },
        { wrong: 'บันจุ', correct: 'บรรจุ', desc: 'บรรจุ (ใช้ รร หัน)' },
        { wrong: 'บันทุก', correct: 'บรรทุก', desc: 'บรรทุก (ใช้ รร หัน)' },

        // ==========================================
        // 2. คำผิดในแวดวงการศึกษา มหาวิทยาลัย และวิชาการ
        // ==========================================
        { wrong: 'นิเทศน์', correct: 'นิเทศ', desc: 'นิเทศ (ไม่มีตัวการันต์)' },
        { wrong: 'นิเทศน์งาน', correct: 'นิเทศงาน', desc: 'นิเทศงาน (ไม่มีตัวการันต์)' },
        { wrong: 'นิเทศน์นักศึกษา', correct: 'นิเทศนักศึกษา', desc: 'นิเทศนักศึกษา (ไม่มีตัวการันต์)' },
        { wrong: 'สหกิต', correct: 'สหกิจ', desc: 'สหกิจ (ใช้ จ จาน)' },
        { wrong: 'สหกิตศึกษา', correct: 'สหกิจศึกษา', desc: 'สหกิจศึกษา (ใช้ จ จาน)' },
        { wrong: 'นักสิกษา', correct: 'นักศึกษา', desc: 'นักศึกษา (ใช้ สระอึ และ ศ ศาลา)' },
        { wrong: 'นักสึกษา', correct: 'นักศึกษา', desc: 'นักศึกษา (ใช้ ศ ศาลา)' },
        { wrong: 'อาจารณ์', correct: 'อาจารย์', desc: 'อาจารย์ (ใช้ ย์ การันต์)' },
        { wrong: 'อาจารย', correct: 'อาจารย์', desc: 'อาจารย์ (มีไม้ทัณฑฆาต/การันต์)' },
        { wrong: 'คณดี', correct: 'คณบดี', desc: 'คณบดี (มี บ ใบไม้)' },
        { wrong: 'อธิการดี', correct: 'อธิการบดี', desc: 'อธิการบดี (มี บ ใบไม้)' },
        { wrong: 'วิทยการจัดการ', correct: 'วิทยาการจัดการ', desc: 'วิทยาการจัดการ (มีสระอา)' },
        { wrong: 'วิทยการ', correct: 'วิทยาการ', desc: 'วิทยาการ (มีสระอา)' },
        { wrong: 'มหาวิทยาลัย์', correct: 'มหาวิทยาลัย', desc: 'มหาวิทยาลัย (ไม่มีการันต์)' },
        { wrong: 'มหาลัย', correct: 'มหาวิทยาลัย', desc: 'มหาวิทยาลัย (ภาษาทางการ)' },
        { wrong: 'นราธิวาสราชนคริน', correct: 'นราธิวาสราชนครินทร์', desc: 'นราธิวาสราชนครินทร์ (มี ทร์ การันต์)' },
        { wrong: 'ทักสะ', correct: 'ทักษะ', desc: 'ทักษะ (ใช้ ษ ฤๅษี)' },
        { wrong: 'ทักสะวิชาการ', correct: 'ทักษะวิชาการ', desc: 'ทักษะวิชาการ' },
        { wrong: 'วิชากาล', correct: 'วิชาการ', desc: 'วิชาการ (ใช้ ร เรือ)' },
        { wrong: 'กิจกรรรม', correct: 'กิจกรรม', desc: 'กิจกรรม (ใช้ ร 2 ตัว)' },
        { wrong: 'ปริญยา', correct: 'ปริญญา', desc: 'ปริญญา (ใช้ ญ หญิง)' },
        { wrong: 'เกียรติบัต', correct: 'เกียรติบัตร', desc: 'เกียรติบัตร (มี ร เรือ)' },
        { wrong: 'วุฒิบัต', correct: 'วุฒิบัตร', desc: 'วุฒิบัตร (มี ร เรือ)' },
        { wrong: 'เกียรตินิยม', correct: 'เกียรตินิยม', desc: 'เกียรตินิยม' },
        { wrong: 'เกียรติประวัติ', correct: 'เกียรติประวัติ', desc: 'เกียรติประวัติ' },
        { wrong: 'โครงกาล', correct: 'โครงการ', desc: 'โครงการ (ใช้ ร เรือ)' },
        { wrong: 'ลักสูตร', correct: 'หลักสูตร', desc: 'หลักสูตร' },
        { wrong: 'วิทยานิพน', correct: 'วิทยานิพนธ์', desc: 'วิทยานิพนธ์ (มี ธ์ การันต์)' },
        { wrong: 'วิจัย์', correct: 'วิจัย', desc: 'วิจัย (ไม่มีตัวการันต์)' },
        { wrong: 'วิจัยท์', correct: 'วิจัย', desc: 'วิจัย (ไม่มีตัวการันต์)' },

        // ==========================================
        // 3. ชื่อจังหวัด อำเภอ และสถานที่ในภาคใต้ & ทั่วไป
        // ==========================================
        { wrong: 'สงขรา', correct: 'สงขลา', desc: 'สงขลา (ใช้ ล ลิง)' },
        { wrong: 'ปัตตานีย์', correct: 'ปัตตานี', desc: 'ปัตตานี (ไม่มีตัวการันต์)' },
        { wrong: 'ปัตานี', correct: 'ปัตตานี', desc: 'ปัตตานี (ใช้ ต เต่า 2 ตัว)' },
        { wrong: 'ยะหลา', correct: 'ยะลา', desc: 'ยะลา (ไม่มี ห หีบ)' },
        { wrong: 'นราทิวาส', correct: 'นราธิวาส', desc: 'นราธิวาส (ใช้ ธ ธง)' },
        { wrong: 'หาดไหญ่', correct: 'หาดใหญ่', desc: 'หาดใหญ่ (ใช้ ไม้ม้วน ใ-)' },
        { wrong: 'สุไหงโกลก', correct: 'สุไหงโก-ลก', desc: 'สุไหงโก-ลก' },
        { wrong: 'ตากไบ', correct: 'ตากใบ', desc: 'ตากใบ (ใช้ ไม้ม้วน ใ-)' },
        { wrong: 'สุคิรินทร์', correct: 'สุคิริน', desc: 'สุคิริน (ไม่มี ทร์ การันต์)' },
        { wrong: 'สนามบินหาดไหญ่', correct: 'สนามบินหาดใหญ่', desc: 'สนามบินหาดใหญ่' },
        { wrong: 'สนามบินนราทิวาส', correct: 'สนามบินนราธิวาส', desc: 'สนามบินนราธิวาส' },
        { wrong: 'กรุงเทพมหานค', correct: 'กรุงเทพมหานคร', desc: 'กรุงเทพมหานคร' },
        { wrong: 'นครศรีธรมราช', correct: 'นครศรีธรรมราช', desc: 'นครศรีธรรมราช (ใช้ รร หัน)' },
        { wrong: 'สุราษธานี', correct: 'สุราษฎร์ธานี', desc: 'สุราษฎร์ธานี (มี ฎร์ การันต์)' },
        { wrong: 'สุราษฎร์ธานีย์', correct: 'สุราษฎร์ธานี', desc: 'สุราษฎร์ธานี (ไม่มี ย์ หลัง นี)' }
    ];

    /**
     * สแกนข้อความเพื่อหาคำผิด
     * @param {string} text
     * @returns {Array<{ wrong: string, correct: string, desc: string, count: number }>}
     */
    function scanText(text) {
        if (!text || typeof text !== 'string') return [];
        const found = [];
        const seen = new Set();

        // 1. ตรวจสอบการพิมพ์สระแอผิด โดยกด 'เ' ซ้ำสองครั้ง (เ + เ)
        const doubleSaraE = /(เเ)/g;
        if (doubleSaraE.test(text)) {
            const matches = text.match(doubleSaraE);
            found.push({
                wrong: 'เเ (เ 2 ตัวติดกัน)',
                rawWrong: 'เเ',
                correct: 'แ (สระแอ)',
                desc: 'ตรวจพบการกด สระเอ (เ) ซ้ำสองครั้งแทน สระแอ (แ)',
                count: matches ? matches.length : 1,
                isSpecial: 'doubleSaraE'
            });
            seen.add('เเ');
        }

        // 2. ตรวจสอบวรรณยุกต์หรือสระลอยซ้ำซ้อน (เช่น ้้ หรือ ่่ หรือ ิิ)
        const duplicateMarks = /([่-๋ิ-ูั็์])\1+/g;
        let dupMatch;
        while ((dupMatch = duplicateMarks.exec(text)) !== null) {
            const char = dupMatch[0];
            if (!seen.has(char)) {
                found.push({
                    wrong: char,
                    rawWrong: char,
                    correct: char.charAt(0),
                    desc: 'พิมพ์วรรณยุกต์/สระบน-ล่างซ้ำซ้อน',
                    count: 1,
                    isSpecial: 'dupMarks'
                });
                seen.add(char);
            }
        }

        // 3. ตรวจสอบคำศัพท์ในคลัง
        for (let i = 0; i < THAI_SPELL_RULES.length; i++) {
            const rule = THAI_SPELL_RULES[i];
            if (seen.has(rule.wrong)) continue;

            // ตรวจว่ามีคำนี้ในข้อความหรือไม่
            if (text.indexOf(rule.wrong) !== -1) {
                // นับจำนวนครั้งที่พบ
                const count = (text.split(rule.wrong).length - 1);
                found.push({
                    wrong: rule.wrong,
                    rawWrong: rule.wrong,
                    correct: rule.correct,
                    desc: rule.desc,
                    count: count
                });
                seen.add(rule.wrong);
            }
        }

        return found;
    }

    /**
     * แทนที่คำผิดในข้อความด้วยคำที่ถูกต้อง
     * @param {string} text 
     * @param {string} wrong 
     * @param {string} correct 
     * @returns {string}
     */
    function fixTextWord(text, wrong, correct) {
        if (!text) return '';
        if (wrong === 'เเ (เ 2 ตัวติดกัน)' || wrong === 'เเ') {
            return text.replace(/เเ/g, 'แ');
        }
        // วรรณยุกต์ซ้ำ
        if (wrong.length > 1 && wrong.charAt(0) === wrong.charAt(1)) {
            return text.split(wrong).join(correct);
        }
        return text.split(wrong).join(correct);
    }

    /**
     * แทนที่คำผิดทั้งหมดในข้อความ
     * @param {string} text 
     * @returns {string}
     */
    function autoCorrectAll(text) {
        if (!text) return '';
        let fixed = text;

        // สระแอ
        fixed = fixed.replace(/เเ/g, 'แ');

        // วรรณยุกต์ซ้ำ
        fixed = fixed.replace(/([่-๋ิ-ูั็์])\1+/g, '$1');

        // คำศัพท์ในพจนานุกรม
        for (let i = 0; i < THAI_SPELL_RULES.length; i++) {
            const rule = THAI_SPELL_RULES[i];
            if (fixed.indexOf(rule.wrong) !== -1) {
                fixed = fixed.split(rule.wrong).join(rule.correct);
            }
        }

        return fixed;
    }

    /**
     * สแกนฟอร์มการจองรถทั้งหมด คืนรายการคำผิดแยกตามฟิลด์
     * @param {HTMLFormElement} form 
     * @returns {Array<{ field: HTMLElement, fieldName: string, typos: Array }>}
     */
    function scanBookingForm(form) {
        const fieldsToCheck = [
            { name: 'purpose', label: 'เพื่อใช้ในงาน (วัตถุประสงค์)' },
            { name: 'route_from', label: 'จากเส้นทาง (จุดเริ่มต้น)' },
            { name: 'route_to', label: 'ถึง (ปลายทาง)' },
            { name: 'controller_name', label: 'ผู้ควบคุมการใช้รถยนต์' },
            { name: 'passenger_names', label: 'รายชื่อผู้ร่วมเดินทาง' }
        ];

        const results = [];

        fieldsToCheck.forEach(item => {
            const el = form ? form.querySelector(`[name="${item.name}"]`) : document.querySelector(`[name="${item.name}"]`);
            if (el && el.value) {
                const typos = scanText(el.value);
                if (typos.length > 0) {
                    results.push({
                        field: el,
                        fieldName: item.label,
                        rawName: item.name,
                        typos: typos
                    });
                }
            }
        });

        return results;
    }

    /**
     * แสดงหน้าต่าง SweetAlert ยืนยันก่อนบันทึก เมื่อพบคำผิด
     * @param {Array} formScanResults 
     * @param {Function} onAutoFixAndSubmit Callback เมื่อผู้ใช้เลือกแก้อัตโนมัติและส่ง
     * @param {Function} onProceedOriginal Callback เมื่อยืนยันส่งข้อมูลเดิม
     * @param {Function} onCancel Callback เมื่อต้องการกลับไปแก้ไขเอง
     */
    function showTypoConfirmDialog(formScanResults, onAutoFixAndSubmit, onProceedOriginal, onCancel) {
        if (typeof Swal === 'undefined') {
            console.warn('SweetAlert2 is not loaded');
            if (confirm('ตรวจพบคำที่อาจสะกดผิด ต้องการส่งต่อหรือไม่?')) {
                onProceedOriginal();
            }
            return;
        }

        // สร้าง HTML แสดงรายการคำผิด
        let html = '<div class="text-start" style="font-size: 0.92rem;">';
        html += '<p class="text-secondary mb-3"><i class="fas fa-info-circle text-primary me-1"></i> ระบบตรวจพบคำที่อาจสะกดผิด หรือพิมพ์คลาดเคลื่อนในแบบฟอร์มขอใช้รถของท่าน เพื่อให้เอกสารราชการมีความถูกต้อง สมบูรณ์ และเป็นมาตรฐาน กรุณาตรวจสอบ:</p>';

        let totalTypos = 0;
        html += '<div class="table-responsive rounded-3 border mb-3" style="max-height: 280px; overflow-y: auto;">';
        html += '<table class="table table-sm table-striped align-middle mb-0">';
        html += '<thead class="table-light sticky-top"><tr>';
        html += '<th style="width: 32%;">ช่องข้อมูล</th>';
        html += '<th style="width: 28%;">คำที่พบ</th>';
        html += '<th style="width: 40%;">คำที่แนะนำ (ถูกต้อง)</th>';
        html += '</tr></thead><tbody>';

        formScanResults.forEach(res => {
            res.typos.forEach(t => {
                totalTypos++;
                html += '<tr>';
                html += `<td class="fw-semibold text-dark small">${res.fieldName}</td>`;
                html += `<td><span class="badge bg-danger-subtle text-danger border border-danger px-2 py-1"><i class="fas fa-times me-1"></i>${escapeHtml(t.wrong)}</span></td>`;
                html += `<td><span class="badge bg-success-subtle text-success border border-success px-2 py-1"><i class="fas fa-check me-1"></i><strong>${escapeHtml(t.correct)}</strong></span><br><small class="text-muted" style="font-size:0.75rem;">${escapeHtml(t.desc)}</small></td>`;
                html += '</tr>';
            });
        });

        html += '</tbody></table></div>';
        html += '<div class="p-2 bg-light rounded text-center small text-muted"><i class="fas fa-magic text-primary me-1"></i> ท่านสามารถกดปุ่มสีเขียวเพื่อ <strong>"แก้ไขคำผิดอัตโนมัติ"</strong> ระบบจะปรับคำในฟอร์มให้ถูกต้องและบันทึกข้อมูลทันที</div>';
        html += '</div>';

        Swal.fire({
            title: `<div class="d-flex align-items-center justify-content-center gap-2"><i class="fas fa-spell-check text-warning fs-3"></i><span>พบคำที่อาจสะกดผิด (${totalTypos} จุด)</span></div>`,
            html: html,
            icon: 'warning',
            showCancelButton: true,
            showDenyButton: true,
            confirmButtonText: '<i class="fas fa-magic me-1"></i> แก้ไขคำผิดอัตโนมัติ แล้วส่งต่อ',
            denyButtonText: '<i class="fas fa-paper-plane me-1"></i> ยืนยันส่งข้อมูลเดิม',
            cancelButtonText: '<i class="fas fa-edit me-1"></i> กลับไปแก้ไขด้วยตนเอง',
            confirmButtonColor: '#198754',
            denyButtonColor: '#6c757d',
            cancelButtonColor: '#dc3545',
            customClass: {
                popup: 'rounded-4 shadow-lg p-3',
                confirmButton: 'btn btn-success px-3 py-2 fw-semibold mx-1',
                denyButton: 'btn btn-secondary px-3 py-2 mx-1',
                cancelButton: 'btn btn-outline-danger px-3 py-2 mx-1'
            },
            buttonsStyling: false,
            width: '650px',
            allowOutsideClick: false
        }).then((result) => {
            if (result.isConfirmed) {
                // 1. แก้ไขอัตโนมัติและส่งต่อ
                if (typeof onAutoFixAndSubmit === 'function') {
                    onAutoFixAndSubmit();
                }
            } else if (result.isDenied) {
                // 2. ยืนยันส่งข้อมูลเดิม
                if (typeof onProceedOriginal === 'function') {
                    onProceedOriginal();
                }
            } else {
                // 3. กดยกเลิกกลับไปแก้เอง Focus ไปยังช่องแรกที่พบคำผิด
                if (formScanResults.length > 0 && formScanResults[0].field) {
                    formScanResults[0].field.focus();
                }
                if (typeof onCancel === 'function') {
                    onCancel();
                }
            }
        });
    }

    /**
     * ติดตั้งการตรวจคำผิดแบบเรียลไทม์ (Live Spellcheck Badges) ใต้ช่องฟอร์ม
     */
    function initRealtimeSpellCheck() {
        const fields = [
            'purpose',
            'route_from',
            'route_to',
            'controller_name',
            'passenger_names'
        ];

        fields.forEach(name => {
            const input = document.querySelector(`[name="${name}"]`);
            if (!input) return;

            // สร้างหรือค้นหาคอนเทนเนอร์แสดงผลเตือนใต้ input
            let feedback = input.parentNode.querySelector('.spellcheck-feedback');
            if (!feedback) {
                feedback = document.createElement('div');
                feedback.className = 'spellcheck-feedback mt-1 small';
                feedback.style.display = 'none';
                input.parentNode.appendChild(feedback);
            }

            let debounceTimer = null;

            const checkHandler = function () {
                clearTimeout(debounceTimer);
                debounceTimer = setTimeout(() => {
                    const text = input.value || '';
                    const typos = scanText(text);

                    if (typos.length === 0) {
                        feedback.style.display = 'none';
                        feedback.innerHTML = '';
                        input.classList.remove('is-invalid-spelling');
                    } else {
                        input.classList.add('is-invalid-spelling');
                        feedback.style.display = 'block';

                        let badgeHtml = '<div class="alert alert-warning py-1 px-2 mb-0 d-flex flex-wrap align-items-center justify-content-between gap-2 shadow-sm rounded-2" style="font-size: 0.82rem;">';
                        badgeHtml += '<div class="d-flex align-items-center flex-wrap gap-1">';
                        badgeHtml += '<i class="fas fa-spell-check text-warning me-1"></i><span class="text-dark fw-semibold">คำแนะนำ:</span> ';

                        typos.slice(0, 3).forEach(t => {
                            badgeHtml += `<span class="badge bg-white text-danger border border-danger-subtle"><del>${escapeHtml(t.wrong)}</del> ➔ <span class="text-success fw-bold">${escapeHtml(t.correct)}</span></span> `;
                        });

                        if (typos.length > 3) {
                            badgeHtml += `<span class="badge bg-light text-secondary">+อีก ${typos.length - 3} คำ</span>`;
                        }

                        badgeHtml += '</div>';
                        badgeHtml += `<button type="button" class="btn btn-xs btn-outline-success py-0 px-2 fw-semibold btn-quick-fix-all" data-target="${name}" style="font-size: 0.78rem;">`;
                        badgeHtml += '<i class="fas fa-magic me-1"></i>แก้คำผิดช่องนี้</button>';
                        badgeHtml += '</div>';

                        feedback.innerHTML = badgeHtml;

                        // ผูกปุ่มแก้คำผิดเฉพาะช่องนี้
                        const btnFix = feedback.querySelector('.btn-quick-fix-all');
                        if (btnFix) {
                            btnFix.addEventListener('click', function (e) {
                                e.preventDefault();
                                input.value = autoCorrectAll(input.value);
                                checkHandler(); // รีสแกนทันที
                            });
                        }
                    }
                }, 350);
            };

            input.addEventListener('input', checkHandler);
            input.addEventListener('change', checkHandler);
            input.addEventListener('blur', checkHandler);

            // รันทันทีหากมีค่าเริ่มต้น (เช่น กรณีแก้ไขข้อมูล หรือ POST error ย้อนกลับมา)
            if (input.value && input.value.trim().length > 0) {
                checkHandler();
            }
        });
    }

    /**
     * ฟังก์ชัน Escape HTML ป้องกัน XSS
     */
    function escapeHtml(str) {
        if (!str) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    // Export module สู่ window
    window.ThaiSpellCheck = {
        scanText: scanText,
        autoCorrectAll: autoCorrectAll,
        scanBookingForm: scanBookingForm,
        showTypoConfirmDialog: showTypoConfirmDialog,
        initRealtimeSpellCheck: initRealtimeSpellCheck,
        rules: THAI_SPELL_RULES
    };

    // Auto initialize on DOM ready
    document.addEventListener('DOMContentLoaded', function () {
        initRealtimeSpellCheck();
    });

})(window);
