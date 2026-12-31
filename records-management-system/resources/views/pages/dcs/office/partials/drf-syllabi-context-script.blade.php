{{--
  DCS PARTIAL: Office Intake partial (drf-syllabi-context-script.blade.php)
  FILE: resources/views/pages/dcs/office/partials/drf-syllabi-context-script.blade.php
  DEBUG: OfficeIntakeHelper + office-intake.js / office-intake.css
--}}
{{--
DCS file: Office DRF syllabi context cascade + Single/Batch mode (separate DRF per course in Batch) + auto title.
All course types use college + program (per-program catalog).
--}}
<script>
(function () {
    const catalog = window.__ofiSyllabiCatalog || {};
    const form = document.getElementById('ofiDrfForm');
    const block = document.getElementById('ofiDrfSyllabiContext');
    const modeInput = document.getElementById('ofiDrfSyllabiMode');
    const modeSwitch = document.getElementById('ofiDrfSyllabiModeSwitch');
    const courseTypeSel = document.getElementById('ofiDrfCourseType');
    const courseTypeMulti = document.getElementById('ofiDrfCourseTypeMulti');
    const courseTypeAllBtn = document.getElementById('ofiDrfCourseTypeAllBtn');
    const courseTypesHiddens = document.getElementById('ofiDrfCourseTypesHiddens');
    const courseTypeMultiHint = document.getElementById('ofiDrfCourseTypeMultiHint');
    const selectedCourseTypesSet = new Set();
    const ALL_COURSE_TYPES_DEFAULT = ['Major', 'GE Courses', 'PE Courses', 'NSTP'];
    const collegeSel = document.getElementById('ofiDrfCollegeId');
    const collegePlural = document.getElementById('ofiDrfCollegePlural');
    const mcPicker = document.getElementById('ofiDrfMultiCollegePicker');
    const mcTrigger = document.getElementById('ofiDrfMultiCollegeTrigger');
    const mcLabel = document.getElementById('ofiDrfMultiCollegeLabel');
    const mcPanel = document.getElementById('ofiDrfMultiCollegePanel');
    const mcList = document.getElementById('ofiDrfMultiCollegeList');
    const mcSelectAllBtn = document.getElementById('ofiDrfMcSelectAll');
    const mcClearBtn = document.getElementById('ofiDrfMcClear');
    const mcHiddens = document.getElementById('ofiDrfCollegeIdsHiddens');
    const programSel = document.getElementById('ofiDrfProgramId');
    const programWrap = document.getElementById('ofiDrfProgramWrap');
    const programPlural = document.getElementById('ofiDrfProgramPlural');
    const mpPicker = document.getElementById('ofiDrfMultiProgramPicker');
    const mpTrigger = document.getElementById('ofiDrfMultiProgramTrigger');
    const mpLabel = document.getElementById('ofiDrfMultiProgramLabel');
    const mpPanel = document.getElementById('ofiDrfMultiProgramPanel');
    const mpList = document.getElementById('ofiDrfMultiProgramList');
    const cpCollegesEl = document.getElementById('ofiDrfCpColleges');
    const cpProgramsEl = document.getElementById('ofiDrfCpPrograms');
    const mpSelectAllBtn = document.getElementById('ofiDrfMpSelectAll');
    const mpClearBtn = document.getElementById('ofiDrfMpClear');
    const mpHiddens = document.getElementById('ofiDrfProgramIdsHiddens');
    let activeCpCollegeId = '';
    const semesterSel = document.getElementById('ofiDrfSemesterId');
    const singleCourseWrap = document.getElementById('ofiDrfSingleCourseWrap');
    const courseSel = document.getElementById('ofiDrfCourseId');
    const schoolYearSel = document.getElementById('ofiDrfSchoolYearId');
    const yearLevelWrap = document.getElementById('ofiDrfYearLevelWrap');
    const yearLevelPicker = document.getElementById('ofiDrfYearLevelPicker');
    const batchWrap = document.getElementById('ofiDrfBatchCoursesWrap');
    const batchProgramTabs = document.getElementById('ofiDrfBatchProgramTabs');
    const batchList = document.getElementById('ofiDrfBatchCoursesList');
    const syllabiHeading = document.getElementById('ofiDrfSyllabiHeading');
    const batchCountEl = document.getElementById('ofiDrfBatchCount');
    const batchSearchEl = document.getElementById('ofiDrfBatchSearch');
    const batchSelectAllBtn = document.getElementById('ofiDrfBatchSelectAll');
    const batchClearBtn = document.getElementById('ofiDrfBatchClear');
    const batchDrfsWrap = document.getElementById('ofiDrfBatchDrfsWrap');
    const batchDrfsSub = document.getElementById('ofiDrfBatchDrfsSub');
    const batchDrfCards = document.getElementById('ofiDrfBatchDrfCards');
    const batchCopyDescBtn = document.getElementById('ofiDrfBatchCopyDescBtn');

    const singleTitleWrap = document.getElementById('ofiDrfSingleTitleWrap');
    const singleOriginatorWrap = document.getElementById('ofiDrfSingleOriginatorWrap');
    const singleDescWrap = document.getElementById('ofiDrfSingleDescWrap');
    const titleInput = document.getElementById('drfTitle');
    const originatorInput = document.getElementById('drfOriginatorName');
    const descInput = document.getElementById('descriptionReason');
    const subSelect = document.getElementById('drfSubTypeId');
    if (!form || !block || !collegeSel) return;

    let titleManual = false;
    let lastAutoTitle = '';
    let seeding = false;
    let recurringSyllabiLock = null;
    let currentCourses = [];
    let allContextCourses = [];
    let currentCollegePrograms = [];
    let selectedCollegeIds = new Set();
    let selectedProgramIds = new Set();
    let activeBatchProgramTab = '';
    let selectedYearLevels = new Set();
    let selectedBatchIds = new Set();
    let usedSelectAll = false;
    /** @type {Object<string, {title: string, titleManual: boolean, originator: string, description: string}>} */
    const batchItemState = {};

    function currentMode() {
        return modeSwitch && modeInput && String(modeInput.value || '').toLowerCase() === 'batch' ? 'batch' : 'single';
    }

    function isSyllabiLikeName(name) {
        const n = String(name || '').toLowerCase();
        return n.indexOf('syllab') !== -1 || n.indexOf('tos') !== -1 || n.indexOf('rubric') !== -1;
    }

    function selectedSubName() {
        if (subSelect && subSelect.tagName === 'SELECT') {
            const opt = subSelect.options[subSelect.selectedIndex];
            return opt ? String(opt.textContent || '') : '';
        }
        if (block && block.getAttribute('data-sub-name')) {
            return String(block.getAttribute('data-sub-name') || '');
        }
        return '';
    }

    function connectorForSub() {
        const n = selectedSubName().toLowerCase();
        if (n.indexOf('tos') !== -1 || n.indexOf('rubric') !== -1) return 'TOS/Rubrics';
        return 'Syllabus';
    }

    function syncSyllabiHeading() {
        if (!syllabiHeading) return;
        const n = selectedSubName().toLowerCase();
        if (n.indexOf('tos') !== -1 || n.indexOf('rubric') !== -1) {
            syllabiHeading.textContent = 'TOS / Rubrics Course Details';
        } else {
            syllabiHeading.textContent = 'Syllabi Course Details';
        }
    }

    function allowedCourseTypesForCurrentCollege() {
        const cid = collegeSel ? String(collegeSel.value || '').trim() : '';
        const map = catalog.allowedCourseTypesByCollege || {};
        if (cid && Array.isArray(map[cid]) && map[cid].length > 0) {
            return map[cid].slice();
        }
        return ALL_COURSE_TYPES_DEFAULT.slice();
    }

    function selectedCourseTypes() {
        if (courseTypeMulti && !courseTypeMulti.hidden) {
            return [...selectedCourseTypesSet];
        }
        const one = courseTypeSel ? String(courseTypeSel.value || '').trim() : '';
        return one ? [one] : [];
    }

    function selectedCourseType() {
        const list = selectedCourseTypes();
        return list.length > 0 ? list[0] : '';
    }

    let courseTypeUserCleared = false;

    function syncCourseTypeMultiUI() {
        const allowed = allowedCourseTypesForCurrentCollege();
        const hasCollege = !!(collegeSel && collegeSel.value);
        const isMulti = !block.hidden && hasCollege && currentMode() === 'batch' && !recurringSyllabiLock && allowed.length > 1;
        const showPills = isMulti;

        // Filter single <select> options to only allowed course types for this college
        if (courseTypeSel) {
            const prevVal = String(courseTypeSel.value || '').trim();
            courseTypeSel.innerHTML = '';
            const ph = document.createElement('option');
            ph.value = '';
            ph.disabled = true;
            ph.hidden = true;
            ph.textContent = 'Select course type…';
            courseTypeSel.appendChild(ph);
            allowed.forEach(function (t) {
                const o = document.createElement('option');
                o.value = t;
                o.textContent = t;
                courseTypeSel.appendChild(o);
            });
            if (prevVal && allowed.includes(prevVal)) {
                courseTypeSel.value = prevVal;
            } else if (allowed.length === 1 && hasCollege && !courseTypeUserCleared) {
                courseTypeSel.value = allowed[0];
            } else {
                courseTypeSel.value = '';
            }
        }

        // Prune selectedCourseTypesSet to allowed
        [...selectedCourseTypesSet].forEach(function (t) {
            if (!allowed.includes(t)) selectedCourseTypesSet.delete(t);
        });
        if (!isMulti && selectedCourseTypesSet.size > 1) {
            const first = [...selectedCourseTypesSet][0];
            selectedCourseTypesSet.clear();
            if (first) selectedCourseTypesSet.add(first);
        }
        if (showPills && !courseTypeUserCleared && selectedCourseTypesSet.size === 0 && courseTypeSel && courseTypeSel.value) {
            selectedCourseTypesSet.add(courseTypeSel.value);
        }

        if (courseTypeSel) {
            courseTypeSel.hidden = showPills;
            courseTypeSel.classList.toggle('is-ofi-hidden', showPills);
            courseTypeSel.disabled = block.hidden || !hasCollege || !!recurringSyllabiLock;
            courseTypeSel.required = !block.hidden && hasCollege && !showPills;
            if (showPills) {
                const first = [...selectedCourseTypesSet][0] || '';
                courseTypeSel.value = first;
            }
        }
        if (courseTypeMulti) {
            courseTypeMulti.hidden = !showPills;
            courseTypeMulti.innerHTML = '';
            if (showPills) {
                allowed.forEach(function (t) {
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    const isOn = selectedCourseTypesSet.has(t);
                    btn.className = 'ofi-ct-pill' + (isOn ? ' is-active' : '');
                    btn.innerHTML = (isOn ? '<i class="fa-solid fa-check" aria-hidden="true"></i> ' : '') + t;
                    btn.addEventListener('click', function () {
                        if (isMulti) {
                            if (selectedCourseTypesSet.has(t)) {
                                selectedCourseTypesSet.delete(t);
                            } else {
                                selectedCourseTypesSet.add(t);
                            }
                        } else {
                            if (selectedCourseTypesSet.has(t)) {
                                selectedCourseTypesSet.clear();
                            } else {
                                selectedCourseTypesSet.clear();
                                selectedCourseTypesSet.add(t);
                            }
                        }
                        courseTypeUserCleared = selectedCourseTypesSet.size === 0;
                        if (courseTypeSel) {
                            courseTypeSel.value = [...selectedCourseTypesSet][0] || '';
                        }
                        syncCourseTypeMultiUI();
                        if (courseTypeSel) courseTypeSel.dispatchEvent(new Event('change', { bubbles: true }));
                    });
                    courseTypeMulti.appendChild(btn);
                });
            }
        }
        if (courseTypeAllBtn) {
            courseTypeAllBtn.hidden = !isMulti;
            if (isMulti) {
                const allSelected = allowed.length > 0 && allowed.every(function (t) { return selectedCourseTypesSet.has(t); });
                courseTypeAllBtn.textContent = allSelected ? 'Clear' : 'All';
            }
        }
        if (courseTypeMultiHint) {
            courseTypeMultiHint.hidden = !(isMulti && selectedCourseTypesSet.size > 1);
        }
        if (courseTypesHiddens) {
            courseTypesHiddens.innerHTML = '';
            if (!block.hidden && hasCollege) {
                selectedCourseTypes().forEach(function (t) {
                    const h = document.createElement('input');
                    h.type = 'hidden';
                    h.name = 'courseTypes[]';
                    h.value = t;
                    courseTypesHiddens.appendChild(h);
                });
            }
        }
    }

    if (courseTypeAllBtn) {
        courseTypeAllBtn.addEventListener('click', function () {
            const allowed = allowedCourseTypesForCurrentCollege();
            const allSelected = allowed.length > 0 && allowed.every(function (t) { return selectedCourseTypesSet.has(t); });
            if (allSelected) {
                selectedCourseTypesSet.clear();
                courseTypeUserCleared = true;
            } else {
                allowed.forEach(function (t) { selectedCourseTypesSet.add(t); });
                courseTypeUserCleared = false;
            }
            if (courseTypeSel) {
                courseTypeSel.value = [...selectedCourseTypesSet][0] || '';
            }
            syncCourseTypeMultiUI();
            if (courseTypeSel) courseTypeSel.dispatchEvent(new Event('change', { bubbles: true }));
        });
    }

    function selectedSubTypeId() {
        const lockedHidden = form ? form.querySelector('input[type="hidden"][name="subTypeId"]') : null;
        if (lockedHidden && String(lockedHidden.value || '').trim() !== '') {
            return String(lockedHidden.value || '').trim();
        }
        if (!subSelect) return '';
        return String(subSelect.value || '').trim();
    }

    function sortCoursesByCode(list) {
        return (list || []).slice().sort(function (a, b) {
            const ca = String(a.course_code || '');
            const cb = String(b.course_code || '');
            const codeCmp = ca.localeCompare(cb, undefined, { sensitivity: 'base' });
            if (codeCmp !== 0) return codeCmp;
            return String(a.course_name || '').localeCompare(String(b.course_name || ''), undefined, { sensitivity: 'base' });
        });
    }

    function fillSelect(select, items, valueKey, labelKey, placeholder, keepValue) {
        if (!select) return;
        const previous = keepValue ? String(select.value || '') : '';
        select.innerHTML = '';
        const ph = document.createElement('option');
        ph.value = '';
        ph.textContent = placeholder;
        ph.disabled = true;
        ph.hidden = true;
        select.appendChild(ph);
        (items || []).forEach(function (item) {
            const opt = document.createElement('option');
            opt.value = String(item[valueKey]);
            opt.textContent = String(item[labelKey] || '');
            if (item.course_type) opt.dataset.courseType = item.course_type;
            if (item.year_level) opt.dataset.yearLevel = item.year_level;
            select.appendChild(opt);
        });
        if (previous && [...select.options].some(function (o) { return o.value === previous && !o.disabled; })) {
            select.value = previous;
        } else {
            ph.selected = true;
        }
    }

    function setEnabled(select, on, required) {
        if (!select) return;
        select.disabled = !on;
        select.required = !!on && !!required;
        if (!on) select.value = '';
    }

    function setProgramWrapVisible(show) {
        if (!programWrap) return;
        programWrap.hidden = !show;
        programWrap.classList.toggle('is-ofi-hidden', !show);
    }

    function toggleSingleOnlyFields(showSingle) {
        [
            { wrap: singleTitleWrap, input: titleInput },
            { wrap: singleOriginatorWrap, input: originatorInput },
        ].forEach(function (item) {
            if (item.wrap) {
                item.wrap.hidden = !showSingle;
                item.wrap.style.display = showSingle ? '' : 'none';
            }
            if (item.input) {
                item.input.disabled = !showSingle;
                item.input.required = !!showSingle;
            }
        });
        // Description / Reason for Request stays visible & required in both Single and Batch modes
        // and is applied to every printed DRF in the batch.
        if (singleDescWrap) {
            singleDescWrap.hidden = false;
            singleDescWrap.style.display = '';
        }
        if (descInput) {
            descInput.disabled = false;
            descInput.required = true;
        }
    }

    function selectText(select) {
        if (!select || select.selectedIndex < 0) return '';
        const opt = select.options[select.selectedIndex];
        return opt && opt.value ? String(opt.textContent || '').trim() : '';
    }

    function isMultiCollegeMode() {
        return false;
    }

    function activeCollegeIds() {
        return collegeSel && collegeSel.value ? [String(collegeSel.value)] : [];
    }

    function collegeMetaById(cid) {
        const key = String(cid || '');
        return (catalog.colleges || []).find(function (c) { return String(c.college_id) === key; }) || null;
    }

    function activeProgramIds() {
        if (selectedProgramIds.size > 0) {
            return [...selectedProgramIds].filter(Boolean);
        }
        return programSel && programSel.value ? [String(programSel.value)] : [];
    }

    function programMetaById(pid) {
        const key = String(pid || '');
        return currentCollegePrograms.find(function (p) { return String(p.program_id) === key; }) || null;
    }

    function buildTitleForCourseName(courseName, programNameOverride, collegeNameOverride) {
        // Always use the user-selected College dropdown for the document title (never auto-fetch requesting office).
        const leadUnit = selectText(collegeSel) || String(collegeNameOverride || '').trim();
        const firstPid = activeProgramIds()[0] || '';
        const firstProgMeta = firstPid ? programMetaById(firstPid) : null;
        const program = String(programNameOverride || '').trim()
            || (firstProgMeta ? String(firstProgMeta.program_name || '').trim() : '')
            || selectText(programSel);
        const semester = selectText(semesterSel);
        let schoolYear = selectText(schoolYearSel);
        const course = String(courseName || '').trim();
        if (!leadUnit || !program || !course || !semester || !schoolYear) return '';
        schoolYear = schoolYear.replace(/^\s*s\/?y\s*/i, '');
        return leadUnit + ' ' + connectorForSub() + ' for ' + program + ' in ' + course
            + ', ' + semester + ', S/Y ' + schoolYear;
    }

    function buildSingleTitle() {
        return buildTitleForCourseName(selectText(courseSel));
    }

    function resolveCollegeIdForProgram(programIdOverride, collegeIdOverride) {
        if (collegeIdOverride) return String(collegeIdOverride);
        if (programIdOverride) {
            const pMeta = programMetaById(programIdOverride);
            if (pMeta && pMeta._college_id) return String(pMeta._college_id);
        }
        return collegeSel ? String(collegeSel.value || '') : '';
    }

    function candidateCollegeIdsForProgram(programIdOverride, collegeIdOverride) {
        const ids = [];
        const resolved = resolveCollegeIdForProgram(programIdOverride, collegeIdOverride);
        if (resolved) ids.push(resolved);
        const selVal = collegeSel ? String(collegeSel.value || '') : '';
        if (selVal && ids.indexOf(selVal) === -1) ids.push(selVal);
        const pid = String(programIdOverride || (programSel ? programSel.value : '') || '');
        if (pid && pid !== '0' && ids.indexOf('0') === -1) ids.push('0');
        return ids;
    }

    function takenSchoolYearIdsForCourseId(courseId, programIdOverride, collegeIdOverride) {
        const collegeIds = candidateCollegeIdsForProgram(programIdOverride, collegeIdOverride);
        const programId = String(programIdOverride || (programSel ? programSel.value : '') || '');
        const semesterId = semesterSel ? String(semesterSel.value || '') : '';
        const subTypeId = selectedSubTypeId();
        if (!collegeIds.length || !programId || !semesterId || !courseId || !subTypeId) return [];
        const out = [];
        const map = catalog.takenSchoolYearsByCourse || {};
        collegeIds.forEach(function (cid) {
            const key = cid + ':' + programId + ':' + semesterId + ':' + String(courseId) + ':' + subTypeId;
            const raw = map[key] || [];
            raw.forEach(function (id) {
                const s = String(id);
                if (out.indexOf(s) === -1) out.push(s);
            });
        });
        return out;
    }

    function registeredSchoolYearIdsForCourseId(courseId, programIdOverride, collegeIdOverride) {
        const collegeIds = candidateCollegeIdsForProgram(programIdOverride, collegeIdOverride);
        const programId = String(programIdOverride || (programSel ? programSel.value : '') || '');
        const semesterId = semesterSel ? String(semesterSel.value || '') : '';
        const subTypeId = selectedSubTypeId();
        if (!collegeIds.length || !programId || !semesterId || !courseId || !subTypeId) return [];
        const out = [];
        const map = catalog.registeredSchoolYearsByCourse || {};
        collegeIds.forEach(function (cid) {
            const key = cid + ':' + programId + ':' + semesterId + ':' + String(courseId) + ':' + subTypeId;
            const raw = map[key] || [];
            raw.forEach(function (id) {
                const s = String(id);
                if (out.indexOf(s) === -1) out.push(s);
            });
        });
        return out;
    }

    function isCourseRegisteredForSelectedYear(courseId, programIdOverride, collegeIdOverride) {
        const syId = schoolYearSel ? String(schoolYearSel.value || '') : '';
        if (!syId) return false;
        return registeredSchoolYearIdsForCourseId(courseId, programIdOverride, collegeIdOverride).indexOf(syId) !== -1;
    }

    function isCourseTakenForSelectedYear(courseId, programIdOverride, collegeIdOverride) {
        const syId = schoolYearSel ? String(schoolYearSel.value || '') : '';
        if (!syId) return false;
        return takenSchoolYearIdsForCourseId(courseId, programIdOverride, collegeIdOverride).indexOf(syId) !== -1;
    }

    function allowAdditionalFacultyOn() {
        const cb = document.getElementById('ofiDrfAllowAdditionalFaculty');
        return !!(cb && cb.checked);
    }

    function existingOriginatorsForCourse(courseId, programIdOverride, collegeIdOverride) {
        const collegeIds = candidateCollegeIdsForProgram(programIdOverride, collegeIdOverride);
        const programId = String(programIdOverride || (programSel ? programSel.value : '') || '');
        const semesterId = semesterSel ? String(semesterSel.value || '') : '';
        const syId = schoolYearSel ? String(schoolYearSel.value || '') : '';
        const subTypeId = selectedSubTypeId();
        if (!collegeIds.length || !programId || !semesterId || !courseId || !subTypeId || !syId) return [];
        const out = [];
        const map = catalog.existingOriginatorsByCourse || {};
        collegeIds.forEach(function (cid) {
            const key = cid + ':' + programId + ':' + semesterId + ':' + String(courseId) + ':' + subTypeId + ':' + syId;
            const raw = map[key] || [];
            if (Array.isArray(raw)) {
                raw.forEach(function (s) {
                    const clean = String(s || '').trim();
                    if (clean && out.indexOf(clean) === -1) out.push(clean);
                });
            }
        });
        return out;
    }

    function ensureBatchSlots(cid, autoTitle) {
        const cur = batchItemState[cid];
        if (Array.isArray(cur) && cur.length > 0) {
            cur.forEach(function (slot) {
                if (!slot.titleManual && autoTitle) slot.title = autoTitle;
            });
            return cur;
        }
        if (cur && typeof cur === 'object' && !Array.isArray(cur)) {
            if (!cur.titleManual && autoTitle) cur.title = autoTitle;
            batchItemState[cid] = [cur];
            return batchItemState[cid];
        }
        batchItemState[cid] = [{
            title: autoTitle || '',
            titleManual: false,
            originator: '',
            description: '',
        }];
        return batchItemState[cid];
    }

    function updateBatchCount() {
        if (!batchCountEl) return;
        const n = selectedBatchIds.size;
        batchCountEl.textContent = n + ' selected';
        batchCountEl.classList.toggle('has-items', n > 0);
        batchCountEl.classList.remove('is-error');
    }

    function renderBatchDrfCards() {
        if (!batchDrfCards || !batchDrfsWrap) return;
        const isBatch = !block.hidden && currentMode() === 'batch';
        batchDrfsWrap.hidden = !isBatch;
        batchDrfsWrap.classList.toggle('is-ofi-hidden', !isBatch);
        if (!isBatch) {
            batchDrfCards.innerHTML = '';
            if (batchCopyDescBtn) batchCopyDescBtn.hidden = true;
            return;
        }

        const picked = currentCourses.filter(function (c) { return selectedBatchIds.has(String(c.id)); });
        if (batchCopyDescBtn) {
            batchCopyDescBtn.hidden = true;
        }

        batchDrfCards.innerHTML = '';
        if (!picked.length) {
            if (batchDrfsSub) {
                batchDrfsSub.textContent = 'Select courses above — each course gets its own DRF with a separate title and originator (all share the Description below).';
            }
            batchDrfCards.innerHTML = '<div class="ofi-batch-empty">No courses selected yet. Check courses above to generate individual DRF forms.</div>';
            return;
        }

        const showDrfProgramHeaders = selectedProgramIds.size > 1
            || new Set(picked.map(function (c) { return String(c._program_id || ''); }).filter(Boolean)).size > 1;
        let lastDrfProgId = null;
        let globalIdx = 0;

        picked.forEach(function (course) {
            const cid = String(course.id);
            const pid = String(course._program_id || '');
            const cIdVal = String(course._college_id || '');
            const code = String(course.course_code || '').trim();
            const cname = String(course.course_name || '').trim();
            const year = String(course.year_level || '').trim();
            const pName = String(course._program_name || '').trim();
            const pCode = String(course._program_code || '').trim();
            const cName = String(course._college_name || '').trim();
            const autoTitle = buildTitleForCourseName(cname, pName, cName);
            const existingOrigs = existingOriginatorsForCourse(cid, pid, cIdVal);

            if (showDrfProgramHeaders && pid && pid !== lastDrfProgId) {
                lastDrfProgId = pid;
                const pHdr = document.createElement('div');
                pHdr.className = 'ofi-batch-program-head';
                const prefix = (isMultiCollegeMode() && cName) ? (cName + ' · ') : 'Program · ';
                pHdr.textContent = prefix + (pName || ('Program #' + pid)) + (pCode ? (' (' + pCode + ')') : '');
                batchDrfCards.appendChild(pHdr);
            }

            const slots = ensureBatchSlots(cid, autoTitle);
            const firstIdx = globalIdx;
            globalIdx += slots.length;

            const card = document.createElement('div');
            card.className = 'ofi-batch-drf-card';
            card.dataset.courseId = cid;

            const head = document.createElement('div');
            head.className = 'ofi-batch-drf-card-head';
            const badge = document.createElement('span');
            badge.className = 'ofi-batch-drf-badge';
            badge.textContent = slots.length > 1
                ? ('DRF #' + (firstIdx + 1) + '–' + (firstIdx + slots.length))
                : ('DRF #' + (firstIdx + 1));
            head.appendChild(badge);
            if (slots.length > 1) {
                const facBadge = document.createElement('span');
                facBadge.className = 'ofi-batch-faculty-num';
                facBadge.textContent = slots.length + ' faculty · ' + slots.length + ' DRFs';
                head.appendChild(facBadge);
            }
            if (year) {
                const yr = document.createElement('span');
                yr.className = 'ofi-batch-year';
                yr.style.marginLeft = '0';
                yr.textContent = year;
                head.appendChild(yr);
            }
            if (selectedCourseTypes().length > 1 && course.course_type) {
                const ctStr = String(course.course_type);
                const ctLow = ctStr.toLowerCase();
                const ctCls = ctLow === 'major' ? 'is-major'
                    : (ctLow.indexOf('ge') !== -1 ? 'is-ge'
                        : (ctLow.indexOf('pe') !== -1 ? 'is-pe'
                            : (ctLow.indexOf('nstp') !== -1 ? 'is-nstp' : '')));
                const ctBadge = document.createElement('span');
                ctBadge.className = 'ofi-batch-ctype-pill' + (ctCls ? ' ' + ctCls : '');
                ctBadge.textContent = ctStr;
                head.appendChild(ctBadge);
            }
            const courseTitle = document.createElement('span');
            courseTitle.className = 'ofi-batch-drf-course';
            courseTitle.textContent = (code ? (code + ' — ') : '') + cname;
            head.appendChild(courseTitle);
            card.appendChild(head);

            if (existingOrigs.length > 0) {
                const existBanner = document.createElement('div');
                existBanner.className = 'ofi-batch-existing-banner';
                existBanner.innerHTML = '<i class="fa-solid fa-circle-info" aria-hidden="true"></i> ';
                const txt = document.createElement('span');
                txt.textContent = 'Existing submission(s) for this course: ' + existingOrigs.join(', ') + ' — enter a different faculty originator below.';
                existBanner.appendChild(txt);
                card.appendChild(existBanner);
            }

            const hiddenCourseId = document.createElement('input');
            hiddenCourseId.type = 'hidden';
            hiddenCourseId.name = 'courseIds[]';
            hiddenCourseId.value = cid;
            card.appendChild(hiddenCourseId);

            const fields = document.createElement('div');
            fields.className = 'ofi-batch-drf-fields';

            // Shared Document Title (mirrored into each faculty's DRF)
            const titleWrap = document.createElement('div');
            titleWrap.className = 'ofi-batch-drf-full';
            const titleLbl = document.createElement('label');
            titleLbl.innerHTML = 'Document Title <span class="ofi-req">*</span>';
            const titleIn = document.createElement('input');
            titleIn.type = 'text';
            titleIn.required = true;
            titleIn.className = 'ofi-batch-shared-title';
            titleIn.placeholder = 'Enter document title';
            titleIn.value = slots[0].title || autoTitle || '';
            titleWrap.appendChild(titleLbl);
            titleWrap.appendChild(titleIn);
            fields.appendChild(titleWrap);

            const titleHiddens = [];

            // Originators — one input per faculty (each becomes its own DRF)
            const origWrap = document.createElement('div');
            origWrap.className = 'ofi-batch-drf-full';
            const origLbl = document.createElement('label');
            origLbl.innerHTML = 'Originator' + (slots.length > 1 ? 's' : '') + ' <span class="ofi-req">*</span>'
                + (slots.length > 1 ? ' <span style="font-weight:500;text-transform:none;letter-spacing:0;color:#64748b;">— each faculty is saved & printed as a separate DRF</span>' : '');
            origWrap.appendChild(origLbl);

            const origList = document.createElement('div');
            origList.style.cssText = 'display:flex;flex-direction:column;gap:8px;';

            slots.forEach(function (st, slotIdx) {
                const idx = firstIdx + slotIdx;
                const row = document.createElement('div');
                row.className = 'ofi-batch-orig-row';
                row.style.cssText = 'display:flex;align-items:center;gap:8px;';

                const hiddenCid = document.createElement('input');
                hiddenCid.type = 'hidden';
                hiddenCid.name = 'batchItems[' + idx + '][course_id]';
                hiddenCid.value = cid;
                row.appendChild(hiddenCid);

                const hiddenCt = document.createElement('input');
                hiddenCt.type = 'hidden';
                hiddenCt.name = 'batchItems[' + idx + '][course_type]';
                hiddenCt.value = String(course.course_type || selectedCourseType() || '');
                row.appendChild(hiddenCt);

                const hiddenTitle = document.createElement('input');
                hiddenTitle.type = 'hidden';
                hiddenTitle.name = 'batchItems[' + idx + '][drfTitle]';
                hiddenTitle.value = titleIn.value;
                titleHiddens.push(hiddenTitle);
                row.appendChild(hiddenTitle);

                if (slots.length > 1) {
                    const num = document.createElement('span');
                    num.className = 'ofi-batch-faculty-num';
                    num.style.flexShrink = '0';
                    num.textContent = 'Faculty #' + (slotIdx + 1);
                    row.appendChild(num);
                }

                const inWrap = document.createElement('div');
                inWrap.style.cssText = 'flex:1;min-width:0;position:relative;';
                const origIn = document.createElement('input');
                origIn.type = 'text';
                origIn.name = 'batchItems[' + idx + '][originatorName]';
                origIn.required = true;
                origIn.dataset.ofiCourseId = cid;
                if (existingOrigs.length > 0) {
                    origIn.dataset.ofiExistingOriginators = JSON.stringify(existingOrigs);
                }
                const suggestedOrig = String(st.suggestedOriginator || '').trim();
                origIn.placeholder = suggestedOrig
                    ? ('Press Tab to use: ' + suggestedOrig)
                    : (slotIdx > 0 ? 'Enter another faculty / originator' : 'Enter or select faculty / originator (separate with comma if shared)');
                origIn.value = st.originator || '';
                origIn.addEventListener('input', function () {
                    st.originator = this.value;
                    if (suggPill) suggPill.hidden = !suggestedOrig || this.value.trim() !== '';
                });
                origIn.addEventListener('keydown', function (e) {
                    if (e.key === 'Tab' && !e.shiftKey && this.value.trim() === '' && suggestedOrig) {
                        e.preventDefault();
                        this.value = suggestedOrig;
                        st.originator = suggestedOrig;
                        if (suggPill) suggPill.hidden = true;
                        this.dispatchEvent(new Event('input', { bubbles: true }));
                    }
                });
                inWrap.appendChild(origIn);
                let suggPill = null;
                if (suggestedOrig) {
                    suggPill = document.createElement('button');
                    suggPill.type = 'button';
                    suggPill.style.cssText = 'margin-top:5px;display:inline-flex;align-items:center;gap:6px;padding:3px 9px;border-radius:999px;border:1px solid #bfdbfe;background:#eff6ff;color:#1d4ed8;font-size:0.73rem;font-weight:600;cursor:pointer;';
                    suggPill.hidden = origIn.value.trim() !== '';
                    const ico = document.createElement('i');
                    ico.className = 'fa-regular fa-user';
                    ico.setAttribute('aria-hidden', 'true');
                    const txt = document.createElement('span');
                    txt.textContent = 'Previous: ' + suggestedOrig;
                    const hint = document.createElement('span');
                    hint.style.cssText = 'opacity:0.75;font-weight:500;';
                    hint.textContent = '· Tab or click';
                    suggPill.appendChild(ico);
                    suggPill.appendChild(txt);
                    suggPill.appendChild(hint);
                    suggPill.addEventListener('click', function () {
                        origIn.value = suggestedOrig;
                        st.originator = suggestedOrig;
                        suggPill.hidden = true;
                        origIn.focus();
                        origIn.dispatchEvent(new Event('input', { bubbles: true }));
                    });
                    inWrap.appendChild(suggPill);
                }
                row.appendChild(inWrap);
                if (typeof window.ofiAttachOriginatorAutocomplete === 'function') {
                    window.ofiAttachOriginatorAutocomplete(origIn);
                }

                if (slotIdx > 0) {
                    const rmFacBtn = document.createElement('button');
                    rmFacBtn.type = 'button';
                    rmFacBtn.className = 'ofi-batch-rm-faculty-btn';
                    rmFacBtn.title = 'Remove this faculty';
                    rmFacBtn.innerHTML = '<i class="fa-solid fa-xmark" aria-hidden="true"></i>';
                    rmFacBtn.addEventListener('click', function () {
                        slots.splice(slotIdx, 1);
                        renderBatchDrfCards();
                    });
                    row.appendChild(rmFacBtn);
                }
                origList.appendChild(row);
            });

            origWrap.appendChild(origList);

            const addFacBtn = document.createElement('button');
            addFacBtn.type = 'button';
            addFacBtn.className = 'ofi-batch-add-faculty-btn';
            addFacBtn.style.cssText = 'margin-top:8px;align-self:flex-start;';
            addFacBtn.innerHTML = '<i class="fa-solid fa-user-plus" aria-hidden="true"></i> Add another faculty';
            addFacBtn.title = 'Add another originator — saved and printed as a separate DRF for this same course';
            addFacBtn.addEventListener('click', function () {
                slots.push({ title: titleIn.value, titleManual: !!slots[0].titleManual, originator: '', description: '' });
                renderBatchDrfCards();
                const rows = batchDrfCards.querySelectorAll('.ofi-batch-drf-card[data-course-id="' + cid + '"] input[name$="[originatorName]"]');
                if (rows.length) rows[rows.length - 1].focus();
            });
            origWrap.appendChild(addFacBtn);
            fields.appendChild(origWrap);

            titleIn.addEventListener('input', function () {
                const v = this.value;
                const manual = v.trim() !== '' && v.trim() !== buildTitleForCourseName(cname, pName, cName);
                slots.forEach(function (st) { st.title = v; st.titleManual = manual; });
                titleHiddens.forEach(function (h) { h.value = v; });
            });

            card.appendChild(fields);
            batchDrfCards.appendChild(card);
        });

        if (batchDrfsSub) {
            batchDrfsSub.textContent = globalIdx + ' separate DRF' + (globalIdx === 1 ? '' : 's') + ' will be created — one per originator. Use "Add another faculty" to add another originator for the same course; each is saved and printed as a separate DRF.';
        }
    }

    function syncBatchTitles() {
        if (block.hidden || currentMode() !== 'batch') return;
        currentCourses.forEach(function (c) {
            const cid = String(c.id);
            if (!selectedBatchIds.has(cid)) return;
            const auto = buildTitleForCourseName(c.course_name, c._program_name, c._college_name);
            const slots = ensureBatchSlots(cid, auto);
            const card = batchDrfCards ? batchDrfCards.querySelector('.ofi-batch-drf-card[data-course-id="' + cid + '"]') : null;
            if (!card || !auto || (slots[0] && slots[0].titleManual)) return;
            slots.forEach(function (st) { st.title = auto; });
            const shared = card.querySelector('.ofi-batch-shared-title');
            if (shared) shared.value = auto;
            card.querySelectorAll('input[name$="[drfTitle]"]').forEach(function (h) { h.value = auto; });
        });
    }

    function renderBatchCourses() {
        if (!batchList) return;
        const progIds = activeProgramIds();
        const semesterId = semesterSel ? String(semesterSel.value || '') : '';
        const schoolYearId = schoolYearSel ? String(schoolYearSel.value || '') : '';
        if (!progIds.length || !semesterId || !schoolYearId) {
            selectedBatchIds.clear();
            activeBatchProgramTab = '';
            if (batchProgramTabs) {
                batchProgramTabs.hidden = true;
                batchProgramTabs.classList.add('is-ofi-hidden');
                batchProgramTabs.innerHTML = '';
            }
            updateBatchCount();
            batchList.innerHTML = '<div class="ofi-batch-empty">Select course type, college, program(s), semester, and school year to load courses.</div>';
            renderBatchDrfCards();
            return;
        }
        if (!currentCourses.length) {
            selectedBatchIds.clear();
            if (batchProgramTabs) {
                batchProgramTabs.hidden = true;
                batchProgramTabs.classList.add('is-ofi-hidden');
                batchProgramTabs.innerHTML = '';
            }
            updateBatchCount();
            batchList.innerHTML = '<div class="ofi-batch-empty">No courses found for the selected program(s), course type, semester, school year, and year level. Please contact the administrator or the document controller.</div>';
            renderBatchDrfCards();
            return;
        }

        const validIds = new Set(currentCourses.map(function (c) { return String(c.id); }));
        const courseById = {};
        currentCourses.forEach(function (c) { courseById[String(c.id)] = c; });
        [...selectedBatchIds].forEach(function (id) {
            const cObj = courseById[id];
            if (!validIds.has(id) || (!allowAdditionalFacultyOn() && isCourseTakenForSelectedYear(id, cObj && cObj._program_id))) {
                selectedBatchIds.delete(id);
            }
        });

        const query = batchSearchEl ? String(batchSearchEl.value || '').trim().toLowerCase() : '';
        function curriculumMetaForCourse(course) {
            const cId = Number(course && course.curriculum_id || 0);
            const pid = String(course && course._program_id || '');
            let name = String(course && course.curriculum_name || '').trim();
            let status = String(course && course.curriculum_status || 'active').trim();
            let isDefault = false;
            const list = ((catalog.curriculaByProgram || {})[pid]) || [];
            if (cId > 0 && list.length) {
                const found = list.find(function (cur) { return Number(cur.id) === cId; });
                if (found) {
                    name = String(found.curriculum_name || name).trim();
                    status = String(found.status || status).trim();
                    isDefault = !!found.is_default_for_new;
                }
            }
            return { id: cId, name: name, status: status, isDefault: isDefault };
        }
        function courseMatchesQuery(course) {
            if (!query) return true;
            const cMeta = curriculumMetaForCourse(course);
            const hay = (
                String(course.course_code || '') + ' ' +
                String(course.course_name || '') + ' ' +
                String(course.year_level || '') + ' ' +
                String(course._program_code || '') + ' ' +
                String(course._program_name || '') + ' ' +
                String(cMeta.name || '')
            ).toLowerCase();
            return hay.indexOf(query) !== -1;
        }

        // Program tabs when 2+ programs are selected — keep ALL program tabs visible while searching.
        const useTabs = progIds.length > 1;
        if (useTabs) {
            if (!activeBatchProgramTab || progIds.indexOf(activeBatchProgramTab) === -1) {
                activeBatchProgramTab = progIds[0];
            }
        } else {
            activeBatchProgramTab = progIds[0] || '';
        }

        if (batchProgramTabs) {
            if (useTabs) {
                batchProgramTabs.hidden = false;
                batchProgramTabs.classList.remove('is-ofi-hidden');
                batchProgramTabs.innerHTML = '';
                progIds.forEach(function (pid) {
                    const pMeta = programMetaById(pid);
                    const pLabel = pMeta
                        ? (String(pMeta.program_code || '').trim() || String(pMeta.program_name || '').trim())
                        : ('Program #' + pid);
                    const pCourses = currentCourses.filter(function (c) {
                        return String(c._program_id || '') === pid && courseMatchesQuery(c);
                    });
                    const pPicked = pCourses.filter(function (c) { return selectedBatchIds.has(String(c.id)); }).length;
                    const tabBtn = document.createElement('button');
                    tabBtn.type = 'button';
                    tabBtn.role = 'tab';
                    tabBtn.className = 'ofi-batch-prog-tab' + (pid === activeBatchProgramTab ? ' is-active' : '');
                    tabBtn.setAttribute('aria-selected', pid === activeBatchProgramTab ? 'true' : 'false');
                    tabBtn.title = pMeta ? String(pMeta.program_name || pLabel) : pLabel;
                    tabBtn.innerHTML = '<span>' + pLabel + '</span><span class="ofi-batch-prog-tab-count">' + pPicked + '/' + pCourses.length + '</span>';
                    tabBtn.addEventListener('click', function () {
                        activeBatchProgramTab = pid;
                        renderBatchCourses();
                    });
                    batchProgramTabs.appendChild(tabBtn);
                });
            } else {
                batchProgramTabs.hidden = true;
                batchProgramTabs.classList.add('is-ofi-hidden');
                batchProgramTabs.innerHTML = '';
            }
        }

        batchList.innerHTML = '';
        let visibleCount = 0;
        const isBatch = currentMode() === 'batch';

        // Always filter strictly to the active program tab (and search query), sorted by Year Level then Course Code.
        const tabCourses = currentCourses
            .filter(function (c) {
                if (useTabs && String(c._program_id || '') !== activeBatchProgramTab) return false;
                return courseMatchesQuery(c);
            })
            .sort(function (a, b) {
                const ya = String(a.year_level || '').trim();
                const yb = String(b.year_level || '').trim();
                const yCmp = ya.localeCompare(yb, undefined, { numeric: true, sensitivity: 'base' });
                if (yCmp !== 0) return yCmp;
                return String(a.course_code || '').localeCompare(String(b.course_code || ''), undefined, { sensitivity: 'base' });
            });

        let lastYear = null;
        tabCourses.forEach(function (course) {
            const id = String(course.id);
            const pid = String(course._program_id || '');
            const code = String(course.course_code || '').trim();
            const name = String(course.course_name || '').trim();
            const year = String(course.year_level || '').trim();
            visibleCount++;

            if (year && year !== lastYear) {
                lastYear = year;
                const yHead = document.createElement('div');
                yHead.className = 'ofi-batch-year-head';
                yHead.textContent = year;
                batchList.appendChild(yHead);
            }

            const allowExtra = allowAdditionalFacultyOn();
            const isTaken = isCourseTakenForSelectedYear(id, pid, course._college_id);
            const isReg = isCourseRegisteredForSelectedYear(id, pid, course._college_id);
            const blocked = !allowExtra && isTaken;
            const checked = !blocked && selectedBatchIds.has(id);
            const existingOrigs = (isTaken || isReg) ? existingOriginatorsForCourse(id, pid, course._college_id) : [];

            const row = document.createElement('label');
            row.className = 'ofi-batch-row' + (checked ? ' is-checked' : '') + (blocked ? ' is-blocked' : '');

            const cb = document.createElement('input');
            cb.type = 'checkbox';
            cb.value = id;
            cb.checked = checked;
            cb.disabled = blocked || !isBatch || block.hidden;
            cb.addEventListener('change', function () {
                if (this.checked) {
                    selectedBatchIds.add(id);
                } else {
                    selectedBatchIds.delete(id);
                }
                row.classList.toggle('is-checked', this.checked);
                updateBatchCount();
                if (useTabs) {
                    // Refresh tab badge counts immediately
                    renderBatchCourses();
                } else {
                    renderBatchDrfCards();
                }
            });
            row.appendChild(cb);

            if (code) {
                const codeChip = document.createElement('span');
                codeChip.className = 'ofi-batch-code';
                codeChip.textContent = code;
                row.appendChild(codeChip);
            }

            const nameSpan = document.createElement('span');
            nameSpan.className = 'ofi-batch-name';
            nameSpan.textContent = name;
            row.appendChild(nameSpan);

            const rowCt = String(course.course_type || '').trim();
            if (rowCt) {
                const ctLow = rowCt.toLowerCase();
                const ctCls = ctLow === 'major' ? 'is-major'
                    : (ctLow.indexOf('ge') !== -1 ? 'is-ge'
                        : (ctLow.indexOf('pe') !== -1 ? 'is-pe'
                            : (ctLow.indexOf('nstp') !== -1 ? 'is-nstp' : '')));
                const ctPill = document.createElement('span');
                ctPill.className = 'ofi-batch-ctype-pill' + (ctCls ? (' ' + ctCls) : '');
                ctPill.textContent = rowCt;
                row.appendChild(ctPill);
            }

            const currMeta = curriculumMetaForCourse(course);
            if (currMeta.name) {
                const currBadge = document.createElement('span');
                const isPhased = currMeta.status === 'phased_out';
                currBadge.className = 'ofi-batch-curr' + (isPhased ? ' is-phased' : (currMeta.isDefault ? ' is-default' : ' is-old'));
                currBadge.textContent = currMeta.name + (isPhased ? ' • Phased Out' : (currMeta.isDefault ? ' • Default' : ''));
                row.appendChild(currBadge);
            }

            if (blocked) {
                const takenTag = document.createElement('span');
                takenTag.className = 'ofi-batch-taken';
                takenTag.textContent = 'Already requested';
                row.appendChild(takenTag);
            } else if (allowExtra && (isReg || isTaken)) {
                const existTag = document.createElement('span');
                existTag.className = 'ofi-batch-existing';
                const prefix = isReg ? 'Registered' : 'Requested';
                const preview = existingOrigs.length > 0 ? (': ' + existingOrigs.slice(0, 2).join(', ') + (existingOrigs.length > 2 ? ' +' + (existingOrigs.length - 2) : '')) : '';
                existTag.textContent = prefix + preview;
                row.appendChild(existTag);
            }

            batchList.appendChild(row);
        });

        if (visibleCount === 0) {
            batchList.innerHTML = '<div class="ofi-batch-empty">' + (query ? 'No courses match your filter.' : (allCoursesAlreadyRegistered ? 'All courses for this selection are already registered.' : 'No available courses for this program.')) + '</div>';
        }
        if (batchSelectAllBtn) {
            const allowExtraSel = allowAdditionalFacultyOn();
            const selectableInTab = tabCourses.filter(function (c) {
                return allowExtraSel || !isCourseTakenForSelectedYear(String(c.id), c._program_id);
            });
            const allSelectedInTab = selectableInTab.length > 0 && selectableInTab.every(function (c) {
                return selectedBatchIds.has(String(c.id));
            });
            batchSelectAllBtn.textContent = allSelectedInTab ? 'Clear' : 'Select all';
            batchSelectAllBtn.dataset.mode = allSelectedInTab ? 'clear' : 'select';
        }
        updateBatchCount();
        renderBatchDrfCards();
    }

    const lockedCollegeId = collegeSel ? String(collegeSel.dataset.lockedCollegeId || '').trim() : '';
    const lockedCollegeHidden = document.getElementById('ofiDrfLockedCollegeHidden');

    function syncMultiCollegeUI() {
        const isCollegeLocked = lockedCollegeId !== '' && lockedCollegeId !== '0';
        if (collegeSel) {
            collegeSel.hidden = false;
            collegeSel.classList.remove('is-ofi-hidden');
            collegeSel.required = !block.hidden && !isCollegeLocked;
            collegeSel.disabled = block.hidden || !!recurringSyllabiLock || isCollegeLocked;
            if (isCollegeLocked && !block.hidden) {
                collegeSel.value = lockedCollegeId;
            }
        }
        if (lockedCollegeHidden) {
            lockedCollegeHidden.disabled = block.hidden || !isCollegeLocked;
        }
        syncCourseTypeMultiUI();
    }

    function rebuildColleges(keep) {
        const isCollegeLocked = lockedCollegeId !== '' && lockedCollegeId !== '0';
        const allCols = catalog.colleges || [];
        const list = isCollegeLocked
            ? allCols.filter(function (c) { return String(c.college_id) === lockedCollegeId; })
            : allCols;
        fillSelect(collegeSel, list, 'college_id', 'college_name', 'Select college…', keep);
        if (isCollegeLocked && collegeSel) {
            collegeSel.value = lockedCollegeId;
        }
        syncMultiCollegeUI();
    }

    function selectedProgramCollegeId() {
        for (const pid of selectedProgramIds) {
            const m = programMetaById(pid);
            if (m && m._college_id) return String(m._college_id);
        }
        return '';
    }

    function notifyOneCollegeOnly(collegeName) {
        const msg = collegeName
            ? 'Programs can only be selected from one college. Uncheck programs from ' + collegeName + ' first.'
            : 'Programs can only be selected from one college.';
        if (typeof window.dcsShowToast === 'function') {
            window.dcsShowToast(msg, 'error', 'College / Program');
        } else if (typeof window.showOfiAlert === 'function') {
            window.showOfiAlert(msg);
        } else {
            alert(msg);
        }
    }

    function syncMultiProgramUI() {
        const isBatch = !block.hidden && currentMode() === 'batch';
        const hasCollege = activeCollegeIds().length > 0;
        const hasType = !!selectedCourseType();
        const canPick = !block.hidden && hasCollege && hasType && currentCollegePrograms.length > 0;

        if (programSel) {
            const firstPid = [...selectedProgramIds][0] || '';
            programSel.disabled = block.hidden;
            programSel.required = false;
            if (firstPid && [...programSel.options].some(function (o) { return o.value === firstPid; })) {
                programSel.value = firstPid;
            } else {
                programSel.value = '';
            }
        }
        if (mpPicker) {
            mpPicker.hidden = false;
            mpPicker.classList.remove('is-ofi-hidden');
        }
        if (mpTrigger) {
            mpTrigger.disabled = !canPick;
        }
        if (mpHiddens) {
            mpHiddens.innerHTML = isBatch
                ? [...selectedProgramIds].map(function (pid) {
                    return '<input type="hidden" name="programIds[]" value="' + pid + '">';
                }).join('')
                : '';
        }
        if (mpLabel) {
            if (!hasCollege) {
                mpLabel.textContent = 'Select college first…';
            } else if (!hasType) {
                mpLabel.textContent = 'Select course type first…';
            } else if (!currentCollegePrograms.length) {
                mpLabel.textContent = 'No programs available';
            } else if (selectedProgramIds.size === 0) {
                mpLabel.textContent = 'Select college / program';
            } else if (selectedProgramIds.size === 1) {
                const only = programMetaById([...selectedProgramIds][0]);
                mpLabel.textContent = only ? (only.program_name || only.program_code || '1 program selected') : '1 program selected';
            } else {
                mpLabel.textContent = [...selectedProgramIds].map(function (pid) {
                    const m = programMetaById(pid);
                    return m ? (String(m.program_code || '').trim() || String(m.program_name || '').trim()) : pid;
                }).join(', ');
            }
        }
    }

    function renderCpPrograms(collegeId) {
        if (!cpProgramsEl) return;
        activeCpCollegeId = String(collegeId || '');
        const cMeta = collegeMetaById(activeCpCollegeId);
        const cName = cMeta ? String(cMeta.college_name || ('College #' + activeCpCollegeId)) : '';
        const list = currentCollegePrograms.filter(function (p) {
            return String(p._college_id) === activeCpCollegeId;
        });
        const isBatch = currentMode() === 'batch';

        cpProgramsEl.innerHTML = '';

        const head = document.createElement('div');
        head.className = 'ofi-cp-programs-head';
        const titleEl = document.createElement('span');
        titleEl.textContent = cName || 'Programs';
        head.appendChild(titleEl);

        const lockedCid = isBatch ? selectedProgramCollegeId() : '';
        const lockedByOther = !!(isBatch && lockedCid && lockedCid !== activeCpCollegeId);
        const lockedMeta = lockedByOther ? collegeMetaById(lockedCid) : null;
        const lockedName = lockedMeta ? String(lockedMeta.college_name || ('College #' + lockedCid)) : '';

        if (isBatch && list.length > 0) {
            const acts = document.createElement('div');
            acts.className = 'ofi-cp-head-actions';
            const allChecked = list.every(function (p) {
                return selectedProgramIds.has(String(p.program_id));
            });
            const toggleBtn = document.createElement('button');
            toggleBtn.type = 'button';
            toggleBtn.textContent = allChecked ? 'Clear' : 'All';
            if (!allChecked && lockedByOther) toggleBtn.disabled = true;
            toggleBtn.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                if (allChecked) {
                    list.forEach(function (p) { selectedProgramIds.delete(String(p.program_id)); });
                    renderCpColleges(activeCpCollegeId);
                    syncMultiProgramUI();
                    rebuildSemesters(!!recurringSyllabiLock);
                    rebuildSchoolYears(!!recurringSyllabiLock);
                    rebuildCourses(false);
                    syncRecurringSyllabiLockInputs();
                    syncTitle();
                    return;
                }
                if (lockedByOther) {
                    notifyOneCollegeOnly(lockedName);
                    return;
                }
                list.forEach(function (p) { selectedProgramIds.add(String(p.program_id)); });
                renderCpColleges(activeCpCollegeId);
                syncMultiProgramUI();
                rebuildSemesters(true);
                rebuildSchoolYears(true);
                rebuildCourses(true);
                syncRecurringSyllabiLockInputs();
                syncTitle();
            });
            acts.appendChild(toggleBtn);
            head.appendChild(acts);
        }
        cpProgramsEl.appendChild(head);

        if (lockedByOther) {
            const warn = document.createElement('div');
            warn.className = 'ofi-cp-lock-warn';
            warn.setAttribute('role', 'alert');
            const warnText = document.createElement('span');
            warnText.innerHTML = '<i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i> ';
            const msgNode = document.createElement('span');
            msgNode.textContent = 'Programs are already selected from ' + (lockedName || 'another college') + '. Uncheck them first to pick from ' + (cName || 'this college') + '.';
            warnText.appendChild(msgNode);
            warn.appendChild(warnText);

            const switchBtn = document.createElement('button');
            switchBtn.type = 'button';
            switchBtn.className = 'ofi-cp-lock-clear-btn';
            switchBtn.textContent = 'Clear selected';
            switchBtn.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                selectedProgramIds.clear();
                renderCpColleges(activeCpCollegeId);
                syncMultiProgramUI();
                rebuildSemesters(!!recurringSyllabiLock);
                rebuildSchoolYears(!!recurringSyllabiLock);
                rebuildCourses(false);
                syncRecurringSyllabiLockInputs();
                syncTitle();
            });
            warn.appendChild(switchBtn);
            cpProgramsEl.appendChild(warn);
        }

        if (!list.length) {
            const empty = document.createElement('div');
            empty.className = 'ofi-cp-programs-empty';
            empty.textContent = 'No programs for this college';
            cpProgramsEl.appendChild(empty);
            return;
        }

        list.forEach(function (p) {
            const pid = String(p.program_id);
            const checked = selectedProgramIds.has(pid);
            const row = document.createElement('label');
            row.className = 'ofi-cp-program' + (checked ? ' is-checked' : '') + (lockedByOther ? ' is-locked' : '');
            const cb = document.createElement('input');
            cb.type = isBatch ? 'checkbox' : 'radio';
            if (!isBatch) cb.name = 'ofiDrfCpSingleRadio';
            cb.value = pid;
            cb.checked = checked;
            cb.addEventListener('change', function () {
                if (isBatch) {
                    if (this.checked) {
                        const curLocked = selectedProgramCollegeId();
                        if (curLocked && curLocked !== activeCpCollegeId) {
                            this.checked = false;
                            const lm = collegeMetaById(curLocked);
                            notifyOneCollegeOnly(lm ? lm.college_name : '');
                            return;
                        }
                        selectedProgramIds.add(pid);
                    } else {
                        selectedProgramIds.delete(pid);
                    }
                    row.classList.toggle('is-checked', this.checked);
                    renderCpColleges(activeCpCollegeId);
                } else {
                    selectedProgramIds.clear();
                    selectedProgramIds.add(pid);
                    if (mpPanel && mpTrigger) {
                        mpPanel.hidden = true;
                        mpTrigger.setAttribute('aria-expanded', 'false');
                    }
                }
                syncMultiProgramUI();
                rebuildSemesters(isBatch ? true : !!recurringSyllabiLock);
                rebuildSchoolYears(isBatch ? true : !!recurringSyllabiLock);
                rebuildCourses(isBatch);
                syncRecurringSyllabiLockInputs();
                syncTitle();
            });
            const nameEl = document.createElement('span');
            nameEl.textContent = String(p.program_name || ('Program #' + pid));
            row.appendChild(cb);
            row.appendChild(nameEl);
            cpProgramsEl.appendChild(row);
        });
    }

    function renderCpColleges(preferCollegeId) {
        if (!cpCollegesEl) return;
        const types = selectedCourseTypes();
        const selectedCid = collegeSel ? String(collegeSel.value || '') : '';
        const allColleges = catalog.colleges || [];
        const selfContainedIds = (catalog.selfContainedCollegeIds || []).map(String);
        const isSelfContained = selectedCid !== '' && selfContainedIds.includes(selectedCid);
        const ownCollegeOnly = selectedCid !== '' && (types.includes('Major') || isSelfContained);
        const colleges = ownCollegeOnly
            ? allColleges.filter(function (c) { return String(c.college_id) === selectedCid; })
            : allColleges.filter(function (c) {
                const cid = String(c.college_id);
                return cid === selectedCid || !selfContainedIds.includes(cid);
            });

        if (!colleges.length) {
            cpCollegesEl.innerHTML = '<div class="ofi-cp-programs-empty">No colleges found</div>';
            if (cpProgramsEl) cpProgramsEl.innerHTML = '<div class="ofi-cp-programs-empty">No programs</div>';
            return;
        }

        const pickedCid = selectedProgramCollegeId();
        let active = ownCollegeOnly
            ? selectedCid
            : String(preferCollegeId || pickedCid || activeCpCollegeId || selectedCid || colleges[0].college_id || '');
        if (!colleges.some(function (c) { return String(c.college_id) === active; })) {
            active = String(colleges[0].college_id);
        }

        cpCollegesEl.innerHTML = '';
        colleges.forEach(function (c) {
            const cid = String(c.college_id);
            const colProgs = (catalog.programsByCollege || {})[cid] || [];
            const count = colProgs.length;
            const selectedInCol = colProgs.filter(function (p) { return selectedProgramIds.has(String(p.program_id)); }).length;
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'ofi-cp-college' + (cid === active ? ' is-active' : '') + (selectedInCol > 0 ? ' has-picked' : '');
            btn.dataset.collegeId = cid;
            btn.innerHTML = '<span></span><span class="ofi-cp-college-count"></span><i class="fa-solid fa-chevron-right" aria-hidden="true"></i>';
            btn.querySelector('span').textContent = String(c.college_name || ('College #' + cid));
            btn.querySelector('.ofi-cp-college-count').textContent = selectedInCol > 0 ? (selectedInCol + '/' + count) : String(count);

            const activate = function () {
                cpCollegesEl.querySelectorAll('.ofi-cp-college').forEach(function (b) { b.classList.remove('is-active'); });
                btn.classList.add('is-active');
                renderCpPrograms(cid);
            };
            btn.addEventListener('mouseenter', activate);
            btn.addEventListener('focus', activate);
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                activate();
            });
            cpCollegesEl.appendChild(btn);
        });

        renderCpPrograms(active);
    }

    function applyModeUI(mode) {
        const next = (modeSwitch && mode === 'batch') ? 'batch' : 'single';
        if (modeInput) modeInput.value = next;
        syncCourseTypeMultiUI();
        if (modeSwitch) {
            modeSwitch.querySelectorAll('.ofi-mode-btn').forEach(function (btn) {
                const active = btn.dataset.syllabiMode === next;
                btn.classList.toggle('is-active', active);
                btn.setAttribute('aria-selected', active ? 'true' : 'false');
            });
        }
        const isBatch = !block.hidden && next === 'batch';
        block.classList.toggle('is-batch-mode', isBatch);
        if (isBatch && programSel && programSel.value && selectedProgramIds.size === 0) {
            selectedProgramIds.add(String(programSel.value));
            rebuildPrograms(true);
        } else if (!isBatch && selectedProgramIds.size > 0 && programSel && !programSel.value) {
            programSel.value = [...selectedProgramIds][0];
        }
        if (singleCourseWrap) {
            singleCourseWrap.hidden = isBatch;
            singleCourseWrap.classList.toggle('is-ofi-hidden', isBatch);
            if (isBatch) {
                singleCourseWrap.style.setProperty('display', 'none', 'important');
            } else {
                singleCourseWrap.style.removeProperty('display');
            }
        }
        if (batchWrap) {
            batchWrap.hidden = !isBatch;
            batchWrap.classList.toggle('is-ofi-hidden', !isBatch);
        }
        toggleSingleOnlyFields(!isBatch);
        rebuildColleges(true);
        rebuildPrograms(true);
        syncMultiProgramUI();
        rebuildSemesters(true);
        rebuildSchoolYears(true);
        rebuildCourses(true);

        const ready = !block.hidden && activeProgramIds().length > 0 && !!(semesterSel && semesterSel.value && schoolYearSel && schoolYearSel.value);
        if (isBatch) {
            setEnabled(courseSel, false, false);
            renderBatchCourses();
        } else {
            if (batchList) {
                batchList.querySelectorAll('input[name="courseIds[]"]').forEach(function (cb) { cb.disabled = true; });
            }
            setEnabled(courseSel, ready && currentCourses.length > 0, true);
            renderBatchDrfCards();
        }
        syncRecurringSyllabiLockInputs();
        syncTitle();
    }

    function applyCourseTypeLayout(keep) {
        setProgramWrapVisible(true);
        rebuildColleges(true);
        const type = selectedCourseType();
        if (!type || !(collegeSel && collegeSel.value)) {
            setEnabled(semesterSel, false, false);
            setEnabled(courseSel, false, false);
            setEnabled(schoolYearSel, false, false);
            currentCollegePrograms = [];
            selectedProgramIds.clear();
            currentCourses = [];
            allContextCourses = [];
            syncMultiCollegeUI();
            syncMultiProgramUI();
            renderBatchCourses();
            return;
        }
        rebuildPrograms(keep);
    }

    function rebuildPrograms(keep) {
        const types = selectedCourseTypes();
        const selectedCid = collegeSel ? String(collegeSel.value || '') : '';
        const selfContainedIds = (catalog.selfContainedCollegeIds || []).map(String);
        const isSelfContained = selectedCid !== '' && selfContainedIds.includes(selectedCid);
        const ownCollegeOnly = selectedCid !== '' && (types.includes('Major') || isSelfContained);
        const sourceColleges = ownCollegeOnly
            ? [selectedCid]
            : (catalog.colleges || [])
                .map(function (c) { return String(c.college_id); })
                .filter(function (cid) { return cid === selectedCid || !selfContainedIds.includes(cid); });

        const programs = [];
        const seenPids = new Set();
        sourceColleges.forEach(function (cid) {
            const cMeta = collegeMetaById(cid);
            const cName = cMeta ? String(cMeta.college_name || '') : '';
            const cCode = cMeta ? String(cMeta.college_code || '') : '';
            ((catalog.programsByCollege || {})[cid] || []).forEach(function (p) {
                const pid = String(p.program_id);
                if (seenPids.has(pid)) return;
                seenPids.add(pid);
                programs.push(Object.assign({}, p, {
                    _college_id: cid,
                    _college_name: cName,
                    _college_code: cCode,
                }));
            });
        });
        currentCollegePrograms = programs;
        fillSelect(programSel, programs, 'program_id', 'program_name', 'Select program…', keep);
        const validPids = new Set(programs.map(function (p) { return String(p.program_id); }));
        if (!keep) {
            selectedProgramIds.clear();
        } else {
            selectedProgramIds = new Set([...selectedProgramIds].filter(function (pid) { return validPids.has(pid); }));
            if (currentMode() !== 'batch' && selectedProgramIds.size > 1) {
                selectedProgramIds = new Set([[...selectedProgramIds][0]]);
            }
        }
        renderCpColleges();
        syncMultiProgramUI();
    }

    function syncRecurringSyllabiLockInputs() {
        const hintEl = document.getElementById('ofiDrfRecurSyllabiHint');
        const specs = [
            { el: courseTypeSel, name: 'courseType', val: recurringSyllabiLock ? String(recurringSyllabiLock.course_type || '') : '' },
            { el: collegeSel, name: 'collegeId', val: recurringSyllabiLock ? String(recurringSyllabiLock.college_id || '') : '' },
            { el: semesterSel, name: 'semesterId', val: recurringSyllabiLock ? String(recurringSyllabiLock.semester_id || '') : '' },
            { el: schoolYearSel, name: 'schoolYearId', val: recurringSyllabiLock ? String(recurringSyllabiLock.next_school_year_id || '') : '' },
        ];
        form.querySelectorAll('input[type="hidden"][data-ofi-recur-syl-lock="1"]').forEach(function (h) {
            h.remove();
        });
        if (!recurringSyllabiLock || block.hidden) {
            specs.forEach(function (s) {
                if (s.el && !s.el.getAttribute('name')) {
                    s.el.setAttribute('name', s.name);
                }
            });
            if (hintEl) {
                hintEl.hidden = true;
                hintEl.textContent = '';
            }
            return;
        }
        specs.forEach(function (s) {
            if (!s.el) return;
            if (s.val && [...s.el.options].some(function (o) { return o.value === s.val; })) {
                s.el.value = s.val;
            }
            s.el.disabled = true;
            s.el.required = false;
            s.el.removeAttribute('name');
            const hidden = document.createElement('input');
            hidden.type = 'hidden';
            hidden.name = s.name;
            hidden.value = s.val || s.el.value || '';
            hidden.dataset.ofiRecurSylLock = '1';
            form.appendChild(hidden);
        });
        if (hintEl) {
            const prevSy = String(recurringSyllabiLock.school_year || '').trim();
            const nextSy = String(recurringSyllabiLock.next_school_year || recurringSyllabiLock.expected_next_school_year || '').trim();
            hintEl.textContent = 'Recurring from S/Y ' + (prevSy || 'previous') + ' → S/Y ' + (nextSy || 'next')
                + '. Course type, college, semester, and next school year are locked; only courses for S/Y ' + (nextSy || 'the next school year') + ' are shown.';
            hintEl.hidden = false;
        }
    }

    function rebuildSemesters(keep) {
        const ready = activeProgramIds().length > 0 || !!recurringSyllabiLock;
        fillSelect(semesterSel, catalog.semesters || [], 'semester_id', 'semester_name', 'Select semester…', keep || !!recurringSyllabiLock);
        if (recurringSyllabiLock && recurringSyllabiLock.semester_id && semesterSel) {
            semesterSel.value = String(recurringSyllabiLock.semester_id);
        }
        setEnabled(semesterSel, ready && !recurringSyllabiLock, !recurringSyllabiLock);
        if (recurringSyllabiLock && recurringSyllabiLock.semester_id && semesterSel) {
            semesterSel.value = String(recurringSyllabiLock.semester_id);
        }
    }

    function rebuildSchoolYears(keep) {
        const semReady = (activeProgramIds().length > 0 && !!(semesterSel && semesterSel.value)) || !!recurringSyllabiLock;
        const available = catalog.schoolYears || [];
        let placeholder = 'Select school year…';
        if (!semReady) {
            placeholder = 'Select semester first…';
        } else if (!available.length) {
            placeholder = 'No school year in Settings…';
        }
        fillSelect(schoolYearSel, available, 'school_year_id', 'school_year', placeholder, keep || !!recurringSyllabiLock);
        if (recurringSyllabiLock && recurringSyllabiLock.next_school_year_id && schoolYearSel) {
            schoolYearSel.value = String(recurringSyllabiLock.next_school_year_id);
        }
        setEnabled(schoolYearSel, semReady && available.length > 0 && !recurringSyllabiLock, !recurringSyllabiLock);
        if (recurringSyllabiLock && recurringSyllabiLock.next_school_year_id && schoolYearSel) {
            schoolYearSel.value = String(recurringSyllabiLock.next_school_year_id);
        }
    }

    function renderYearLevelPills(courses, keepSelection) {
        if (!yearLevelWrap || !yearLevelPicker) return;
        const years = [...new Set((courses || []).map(function (c) { return String(c.year_level || '').trim(); }).filter(Boolean))]
            .sort(function (a, b) { return a.localeCompare(b, undefined, { numeric: true, sensitivity: 'base' }); });
        if (!years.length) {
            selectedYearLevels.clear();
            yearLevelPicker.innerHTML = '';
            yearLevelWrap.hidden = true;
            yearLevelWrap.classList.add('is-ofi-hidden');
            return;
        }
        if (!keepSelection || selectedYearLevels.size === 0) {
            selectedYearLevels = new Set(years);
        } else {
            const valid = new Set(years);
            const next = new Set([...selectedYearLevels].filter(function (y) { return valid.has(y); }));
            selectedYearLevels = next.size > 0 ? next : new Set(years);
        }
        yearLevelWrap.hidden = false;
        yearLevelWrap.classList.remove('is-ofi-hidden');
        yearLevelPicker.innerHTML = '';
        years.forEach(function (yr) {
            const checked = selectedYearLevels.has(yr);
            const lbl = document.createElement('label');
            lbl.className = 'ofi-year-pill' + (checked ? ' is-checked' : '');
            const cb = document.createElement('input');
            cb.type = 'checkbox';
            cb.value = yr;
            cb.checked = checked;
            cb.addEventListener('change', function () {
                if (this.checked) {
                    selectedYearLevels.add(yr);
                } else {
                    selectedYearLevels.delete(yr);
                }
                lbl.classList.toggle('is-checked', this.checked);
                applyYearLevelCourseFilter(true);
            });
            const txt = document.createElement('span');
            txt.textContent = yr;
            lbl.appendChild(cb);
            lbl.appendChild(txt);
            yearLevelPicker.appendChild(lbl);
        });
    }

    function applyYearLevelCourseFilter(keep) {
        const progIds = activeProgramIds();
        const semesterId = semesterSel ? String(semesterSel.value || '') : '';
        const schoolYearId = schoolYearSel ? String(schoolYearSel.value || '') : '';
        let placeholder = 'Select course…';
        currentCourses = allContextCourses.filter(function (c) {
            if (!selectedYearLevels.size) return false;
            return selectedYearLevels.has(String(c.year_level || '').trim());
        });
        if (!progIds.length || !semesterId || !schoolYearId) {
            placeholder = 'Select semester and school year first…';
        } else if (!allContextCourses.length) {
            placeholder = allCoursesAlreadyRegistered
                ? 'All courses for this selection are already registered.'
                : 'No courses found for the selected program(s), type, semester, and school year — please contact the administrator or the document controller.';
        } else if (!currentCourses.length) {
            placeholder = 'Select at least 1 year level above…';
        }
        fillSelect(courseSel, currentCourses, 'id', 'course_name', placeholder, keep);
        if (courseSel && schoolYearId) {
            const courseLookup = {};
            const distinctCurricula = new Set();
            currentCourses.forEach(function (c) {
                courseLookup[String(c.id)] = c;
                if (Number(c.curriculum_id || 0) > 0) distinctCurricula.add(String(c.curriculum_id));
            });
            const includePhasedNow = document.getElementById('ofiDrfIncludePhasedOut');
            const showCurrInOption = distinctCurricula.size > 1 || !!(includePhasedNow && includePhasedNow.checked);
            const allowExtraSingle = allowAdditionalFacultyOn();
            [...courseSel.options].forEach(function (opt) {
                if (!opt.value) return;
                const cObj = courseLookup[String(opt.value)];
                if (cObj && showCurrInOption && Number(cObj.curriculum_id || 0) > 0) {
                    const pid = String(cObj._program_id || '');
                    const list = ((catalog.curriculaByProgram || {})[pid]) || [];
                    const found = list.find(function (cur) { return Number(cur.id) === Number(cObj.curriculum_id); });
                    const cName = found ? String(found.curriculum_name || '').trim() : String(cObj.curriculum_name || '').trim();
                    const isPhased = (found ? found.status : cObj.curriculum_status) === 'phased_out';
                    const isDef = !!(found && found.is_default_for_new);
                    if (cName) {
                        opt.textContent = opt.textContent + ' [' + cName + (isPhased ? ' — Phased Out' : (isDef ? ' — Default' : '')) + ']';
                    }
                }
                const pid = cObj ? cObj._program_id : undefined;
                const cidVal = cObj ? cObj._college_id : undefined;
                const isTakenOpt = isCourseTakenForSelectedYear(opt.value, pid, cidVal);
                const isRegOpt = isCourseRegisteredForSelectedYear(opt.value, pid, cidVal);
                if (!allowExtraSingle && isTakenOpt) {
                    opt.disabled = true;
                    opt.textContent = opt.textContent + ' (Already requested)';
                    if (courseSel.value === opt.value) courseSel.value = '';
                } else if (allowExtraSingle && (isRegOpt || isTakenOpt)) {
                    const origs = existingOriginatorsForCourse(opt.value, pid, cidVal);
                    const lbl = isRegOpt ? 'Registered' : 'Requested';
                    opt.textContent = opt.textContent + ' (' + lbl + (origs.length ? ': ' + origs.slice(0, 2).join(', ') : '') + ')';
                }
            });
        }
        const isBatch = currentMode() === 'batch';
        block.classList.toggle('is-batch-mode', !block.hidden && isBatch);
        if (singleCourseWrap) {
            singleCourseWrap.hidden = isBatch;
            singleCourseWrap.classList.toggle('is-ofi-hidden', isBatch);
            if (isBatch) {
                singleCourseWrap.style.setProperty('display', 'none', 'important');
            } else {
                singleCourseWrap.style.removeProperty('display');
            }
        }
        setEnabled(courseSel, !isBatch && !!(progIds.length && semesterId && schoolYearId && currentCourses.length > 0), !isBatch);
        if (!keep) selectedBatchIds.clear();
        renderBatchCourses();
        syncBatchTitles();
        syncTitle();
    }

    let allCoursesAlreadyRegistered = false;
    const isRecurringForm = !!form.querySelector('input[name="drfMode"][value="recurring"]');

    function parseSchoolYearStart(label) {
        const m = String(label || '').match(/(\d{4})\s*[-–—]\s*(\d{4})/);
        return m ? Number(m[1]) : null;
    }

    function syncNewDrfSyllabiGuard() {
        const box = document.getElementById('ofiDrfNewSylGuard');
        const titleEl = document.getElementById('ofiDrfNewSylGuardTitle');
        const textEl = document.getElementById('ofiDrfNewSylGuardText');
        const linkEl = document.getElementById('ofiDrfNewSylGuardLink');
        if (!box) return;

        const hideGuard = function () {
            box.hidden = true;
            box.style.display = 'none';
            form.classList.remove('is-new-syl-blocked');
        };

        if (isRecurringForm || block.hidden) {
            hideGuard();
            return;
        }
        const collegeId = collegeSel ? String(collegeSel.value || '') : '';
        const semesterId = semesterSel ? String(semesterSel.value || '') : '';
        const schoolYearId = schoolYearSel ? String(schoolYearSel.value || '') : '';
        const courseType = selectedCourseType();
        const subTypeId = selectedSubTypeId();
        if (!collegeId || !semesterId || !schoolYearId || !courseType || !subTypeId) {
            hideGuard();
            return;
        }

        const syLabel = selectText(schoolYearSel);
        const selStart = parseSchoolYearStart(syLabel);
        const regCtxMap = catalog.registeredContexts || {};
        const ctxCollegeIds = [collegeId];
        activeProgramIds().forEach(function (pid) {
            const pMeta = programMetaById(pid);
            const pcid = pMeta && pMeta._college_id ? String(pMeta._college_id) : '';
            if (pcid && ctxCollegeIds.indexOf(pcid) === -1) ctxCollegeIds.push(pcid);
        });
        const regList = [];
        const seenRegSy = new Set();
        ctxCollegeIds.forEach(function (cidKey) {
            const list = regCtxMap[cidKey + ':' + semesterId + ':' + courseType.toLowerCase() + ':' + subTypeId] || [];
            list.forEach(function (item) {
                const k = String(item.school_year_id || '');
                if (k && !seenRegSy.has(k)) {
                    seenRegSy.add(k);
                    regList.push(item);
                }
            });
        });
        const collegeName = selectText(collegeSel) || 'this college';
        const semesterName = selectText(semesterSel) || 'this semester';

        const setRecurLink = function (regItem, targetSyId) {
            if (!linkEl) return;
            const baseHref = linkEl.dataset.baseHref || linkEl.getAttribute('href') || '';
            if (!linkEl.dataset.baseHref) linkEl.dataset.baseHref = baseHref;
            try {
                const u = new URL(baseHref, window.location.origin);
                if (regItem && regItem.document_no) u.searchParams.set('recur_doc_no', String(regItem.document_no));
                if (regItem && regItem.request_id) u.searchParams.set('recur_request_id', String(regItem.request_id));
                if (targetSyId) u.searchParams.set('target_sy_id', String(targetSyId));
                linkEl.setAttribute('href', u.pathname + u.search);
            } catch (_) {}
        };

        // Case 1: An earlier S/Y is already registered for this College + Course Type + Semester → must use Recurring DRF.
        const earlierReg = selStart !== null
            ? regList.find(function (r) { return Number(r.start_year || 0) < selStart; })
            : null;
        if (earlierReg) {
            if (titleEl) titleEl.textContent = 'Use Recurring DRF instead';
            if (textEl) {
                textEl.textContent = 'A registered document already exists for ' + collegeName + ' (' + courseType + ', ' + semesterName
                    + ', S/Y ' + earlierReg.school_year + '). To request S/Y ' + syLabel + ', please use Recurring DRF instead of New DRF.';
            }
            setRecurLink(earlierReg, schoolYearId);
            if (linkEl) linkEl.hidden = false;
            box.hidden = false;
            box.style.display = 'flex';
            form.classList.add('is-new-syl-blocked');
            return;
        }

        // Case 2: All configured courses for this S/Y are already requested or registered.
        // Skip blocking when "Allow additional faculty submission" is checked.
        if (!allowAdditionalFacultyOn()) {
            const progIds = activeProgramIds();
            const allTaken = allContextCourses.length > 0 && allContextCourses.every(function (c) {
                return isCourseTakenForSelectedYear(String(c.id), c._program_id);
            });
            if (progIds.length > 0 && (allCoursesAlreadyRegistered || allTaken)) {
                const sameSyReg = regList.find(function (r) { return String(r.school_year_id) === schoolYearId; }) || null;
                if (titleEl) titleEl.textContent = 'All courses for S/Y ' + syLabel + ' are already requested or registered';
                if (textEl) {
                    textEl.textContent = 'Every course for ' + collegeName + ' (' + courseType + ', ' + semesterName + ', S/Y ' + syLabel
                        + ') is already requested or registered. Check "Allow additional faculty submission" below if submitting for another faculty.'
                        + (sameSyReg ? ' Or use Recurring DRF for the next school year.' : '');
                }
                if (sameSyReg) setRecurLink(sameSyReg, '');
                if (linkEl) linkEl.hidden = !sameSyReg;
                box.hidden = false;
                box.style.display = 'flex';
                form.classList.add('is-new-syl-blocked');
                return;
            }
        }

        hideGuard();
    }

    function rebuildCourses(keep) {
        const types = selectedCourseTypes();
        const type = types[0] || '';
        const progIds = activeProgramIds();
        const semesterId = semesterSel ? String(semesterSel.value || '') : '';
        const schoolYearId = schoolYearSel ? String(schoolYearSel.value || '') : '';
        const currSel = document.getElementById('ofiDrfCurriculumId');
        const currWrap = document.getElementById('ofiDrfCurriculumWrap');
        const includePhasedChk = document.getElementById('ofiDrfIncludePhasedOut');
        const includePhased = !!(includePhasedChk && includePhasedChk.checked);

        // Populate Curriculum Version dropdown from selected programs
        if (currSel && currWrap) {
            const prevCurr = String(currSel.value || '');
            const currMap = catalog.curriculaByProgram || {};
            const availCurricula = [];
            progIds.forEach(function (pid) {
                (currMap[pid] || []).forEach(function (cur) {
                    if (!includePhased && cur.status === 'phased_out') return;
                    availCurricula.push(cur);
                });
            });
            if (availCurricula.length > 0) {
                currWrap.hidden = false;
                currWrap.classList.remove('is-ofi-hidden');
                currSel.innerHTML = '';
                const allOpt = document.createElement('option');
                allOpt.value = '';
                allOpt.textContent = includePhased ? 'All curricula (incl. phased out)' : 'All active curricula';
                currSel.appendChild(allOpt);
                availCurricula.forEach(function (cur) {
                    const tag = cur.status === 'phased_out' ? ' [Phased Out]' : (cur.is_default_for_new ? ' [Default]' : '');
                    const opt = document.createElement('option');
                    opt.value = String(cur.id);
                    opt.textContent = String(cur.curriculum_name || '') + tag;
                    currSel.appendChild(opt);
                });
                if (prevCurr && availCurricula.some(function (cur) { return String(cur.id) === prevCurr; })) {
                    currSel.value = prevCurr;
                }
            } else {
                currWrap.hidden = true;
                currWrap.classList.add('is-ofi-hidden');
                currSel.value = '';
            }
        }
        const selectedCurrId = currSel ? String(currSel.value || '') : '';
        const selectedSyStart = parseSchoolYearStart(selectText(schoolYearSel));
        function resolveCohortCurriculumId(pid, yearLabel) {
            if (!selectedSyStart || !yearLabel) return null;
            const list = ((catalog.curriculaByProgram || {})[pid] || []).filter(function (cur) {
                return String(cur.status || 'active') === 'active';
            });
            if (list.length < 2) return null;
            const hasDated = list.some(function (cur) { return Number(cur.effective_year || 0) > 0; });
            if (!hasDated) return null;
            const m = String(yearLabel).trim().match(/^([1-6])/);
            if (!m) return null;
            const entryYear = selectedSyStart - (Number(m[1]) - 1);
            const sorted = list.slice().sort(function (a, b) {
                const ea = Number(a.effective_year || 0) > 0 ? Number(a.effective_year) : 0;
                const eb = Number(b.effective_year || 0) > 0 ? Number(b.effective_year) : 0;
                const cmp = eb - ea;
                return cmp !== 0 ? cmp : (Number(b.id) - Number(a.id));
            });
            for (let i = 0; i < sorted.length; i++) {
                const eff = Number(sorted[i].effective_year || 0) > 0 ? Number(sorted[i].effective_year) : 0;
                if (eff <= entryYear) return Number(sorted[i].id);
            }
            return Number(sorted[sorted.length - 1].id);
        }

        const combined = [];
        let matchedBeforeRegisteredFilter = 0;
        if (progIds.length && semesterId && schoolYearId) {
            progIds.forEach(function (pid) {
                const pMeta = programMetaById(pid);
                const pName = pMeta ? String(pMeta.program_name || '') : '';
                const pCode = pMeta ? String(pMeta.program_code || '') : '';
                const cId = pMeta && pMeta._college_id ? String(pMeta._college_id) : (collegeSel ? String(collegeSel.value || '') : '');
                const cName = pMeta && pMeta._college_name ? String(pMeta._college_name) : selectText(collegeSel);
                const key = pid + ':' + semesterId;
                const raw = (catalog.coursesByProgramSemester || {})[key] || [];
                const matchingContext = raw.filter(function (c) {
                    const year = String(c.year_level || '').trim();
                    const ct = String(c.course_type || '').trim();
                    if (year === '' || ct === '' || (types.length > 0 && !types.includes(ct))) return false;
                    const cCurr = Number(c.curriculum_id || 0);
                    if (cCurr > 0) {
                        if (!includePhased && String(c.curriculum_status || 'active') === 'phased_out') return false;
                        if (selectedCurrId && String(cCurr) !== selectedCurrId) return false;
                        // When viewing "All active curricula" (not phased-out), match each year level to its cohort's curriculum.
                        if (!selectedCurrId && !includePhased) {
                            const cohortCurrId = resolveCohortCurriculumId(pid, year);
                            if (cohortCurrId !== null && cCurr !== cohortCurrId) return false;
                        }
                        return true;
                    }
                    const cSy = c.school_year_id !== undefined && c.school_year_id !== null ? String(c.school_year_id) : '';
                    if (!cSy || cSy === '0' || cSy !== schoolYearId) return false;
                    return true;
                });
                matchedBeforeRegisteredFilter += matchingContext.length;
                const allowExtraList = allowAdditionalFacultyOn();
                const filtered = sortCoursesByCode(matchingContext.filter(function (c) {
                    return allowExtraList || !isCourseRegisteredForSelectedYear(c.id, pid, cId);
                }));
                filtered.forEach(function (c) {
                    combined.push(Object.assign({}, c, {
                        _program_id: pid,
                        _program_name: pName,
                        _program_code: pCode,
                        _college_id: cId,
                        _college_name: cName,
                    }));
                });
            });
        }
        // Also pull shared (program_id = null) GE / PE / NSTP courses when any shared type is selected
        const sharedTypesSelected = types.filter(function (t) { return t !== 'Major'; });
        if (sharedTypesSelected.length > 0 && semesterId && schoolYearId) {
            const sharedRaw = (catalog.coursesBySharedSemester || {})[semesterId] || [];
            const seenCombinedIds = new Set(combined.map(function (c) { return String(c.id); }));
            const cIdCur = collegeSel ? String(collegeSel.value || '') : '';
            const cNameCur = selectText(collegeSel);
            const allowExtraList = allowAdditionalFacultyOn();
            const sharedMatched = sharedRaw.filter(function (c) {
                const ct = String(c.course_type || '').trim();
                if (!sharedTypesSelected.includes(ct)) return false;
                if (seenCombinedIds.has(String(c.id))) return false;
                return true;
            });
            matchedBeforeRegisteredFilter += sharedMatched.length;
            sortCoursesByCode(sharedMatched.filter(function (c) {
                return allowExtraList || !isCourseRegisteredForSelectedYear(c.id, '', cIdCur);
            })).forEach(function (c) {
                seenCombinedIds.add(String(c.id));
                combined.push(Object.assign({}, c, {
                    _program_id: '',
                    _program_name: String(c.course_type || 'Shared'),
                    _program_code: String(c.course_type || 'SHARED'),
                    _college_id: cIdCur,
                    _college_name: cNameCur,
                }));
            });
        }
        allCoursesAlreadyRegistered = matchedBeforeRegisteredFilter > 0 && combined.length === 0;
        allContextCourses = combined;
        // Remove any previously selected batch IDs that are no longer available.
        const availableIds = new Set(combined.map(function (c) { return String(c.id); }));
        [...selectedBatchIds].forEach(function (id) {
            if (!availableIds.has(id)) selectedBatchIds.delete(id);
        });
        renderYearLevelPills(allContextCourses, keep);
        applyYearLevelCourseFilter(keep);
        syncNewDrfSyllabiGuard();
    }

    function syncTitle() {
        if (currentMode() === 'batch') {
            syncBatchTitles();
            return;
        }
        if (!titleInput || titleManual || seeding) return;
        const next = buildSingleTitle();
        if (next) {
            titleInput.value = next;
            lastAutoTitle = next;
        } else if (lastAutoTitle && String(titleInput.value || '').trim() === lastAutoTitle) {
            titleInput.value = '';
            lastAutoTitle = '';
        }
    }

    function showContext(on) {
        block.hidden = !on;
        block.classList.toggle('is-ofi-hidden', !on);
        if (modeInput) modeInput.disabled = !on;
        const nonCollegeErr = document.getElementById('ofiDrfNonCollegeErr');
        if (nonCollegeErr) {
            form.classList.toggle('is-new-syl-blocked', !!on);
            if (on) {
                toggleSingleOnlyFields(true);
                if (modeSwitch) modeSwitch.hidden = true;
                if (batchWrap) { batchWrap.hidden = true; batchWrap.classList.add('is-ofi-hidden'); }
                if (batchDrfsWrap) { batchDrfsWrap.hidden = true; batchDrfsWrap.classList.add('is-ofi-hidden'); }
            }
            return;
        }
        if (!on) {
            if (modeInput) modeInput.value = 'single';
            toggleSingleOnlyFields(true);
            setEnabled(courseTypeSel, false, false);
            setEnabled(collegeSel, false, false);
            setEnabled(programSel, false, false);
            setEnabled(semesterSel, false, false);
            setEnabled(courseSel, false, false);
            setEnabled(schoolYearSel, false, false);
            if (batchList) {
                batchList.querySelectorAll('input[name="courseIds[]"]').forEach(function (cb) { cb.disabled = true; });
            }
            if (batchDrfCards) batchDrfCards.innerHTML = '';
            if (batchDrfsWrap) {
                batchDrfsWrap.hidden = true;
                batchDrfsWrap.classList.add('is-ofi-hidden');
            }
            if (courseTypeSel) courseTypeSel.value = '';
            collegeSel.value = '';
            if (titleInput && lastAutoTitle && String(titleInput.value || '').trim() === lastAutoTitle) {
                titleInput.value = '';
                lastAutoTitle = '';
                titleManual = false;
            }
            return;
        }
        setEnabled(courseTypeSel, !recurringSyllabiLock, !recurringSyllabiLock);
        rebuildColleges(true);
        applyCourseTypeLayout(true);
        rebuildSemesters(true);
        rebuildSchoolYears(true);
        rebuildCourses(true);
        applyModeUI(currentMode());
        syncCourseTypeMultiUI();
        syncRecurringSyllabiLockInputs();
    }

    window.__ofiApplyRecurringSyllabiLock = function (recurSyl) {
        if (!recurSyl || typeof recurSyl !== 'object') return;
        const preservedBatch = new Set(selectedBatchIds);
        recurringSyllabiLock = recurSyl;
        if (block.hidden) {
            window.__ofiSyncSyllabiContext();
        }
        if (block.hidden) return;
        seeding = true;
        try {
            rebuildColleges(false);
            if (collegeSel && recurSyl.college_id) {
                collegeSel.disabled = false;
                collegeSel.value = String(recurSyl.college_id);
            }
            if (courseTypeSel && recurSyl.course_type) {
                courseTypeSel.disabled = false;
                courseTypeSel.value = String(recurSyl.course_type);
            }
            applyCourseTypeLayout(false);
            const progIds = Array.isArray(recurSyl.program_ids)
                ? recurSyl.program_ids.map(function (id) { return String(id); }).filter(Boolean)
                : [];
            selectedProgramIds = new Set(progIds);
            rebuildPrograms(true);
            if (programSel && progIds.length > 0) {
                programSel.value = progIds[0];
            }
            syncMultiProgramUI();
            rebuildSemesters(true);
            if (semesterSel && recurSyl.semester_id) {
                semesterSel.value = String(recurSyl.semester_id);
            }
            rebuildSchoolYears(true);
            if (schoolYearSel && recurSyl.next_school_year_id) {
                schoolYearSel.value = String(recurSyl.next_school_year_id);
            }
            preservedBatch.forEach(function (cid) { selectedBatchIds.add(cid); });
            const preserveSeededBatch = selectedBatchIds.size > 0;
            rebuildCourses(preserveSeededBatch);
            applyModeUI(currentMode());
            syncRecurringSyllabiLockInputs();
        } finally {
            seeding = false;
        }
        titleManual = false;
        syncTitle();
        renderBatchDrfCards();
        if (typeof window.__ofiRefreshDrfSignatories === 'function') {
            window.__ofiRefreshDrfSignatories();
        }
    };

    window.__ofiClearRecurringSyllabiLock = function () {
        recurringSyllabiLock = null;
        syncRecurringSyllabiLockInputs();
    };

    window.__ofiResetDrfTitle = function () {
        if (seeding) return;
        titleManual = false;
        lastAutoTitle = '';
        if (titleInput) titleInput.value = '';
    };

    window.__ofiSyncSyllabiContext = function () {
        const kindRadio = form.querySelector('input[name="docTypeKind"]:checked');
        const kindHidden = form.querySelector('input[type="hidden"][name="docTypeKind"]');
        const kind = kindRadio ? String(kindRadio.value || '') : (kindHidden ? String(kindHidden.value || '') : '');
        const show = kind === 'internal' && isSyllabiLikeName(selectedSubName());
        showContext(show);
        if (show) {
            syncSyllabiHeading();
            rebuildSchoolYears(true);
            rebuildCourses(true);
            syncTitle();
        }
    };

    function applySeed() {
        const seedEl = document.getElementById('ofiDrfSyllabiSeed');
        const progIdsSeedEl = document.getElementById('ofiDrfProgramIdsSeed');
        const batchSeedEl = document.getElementById('ofiDrfBatchCoursesSeed');
        const batchItemsSeedEl = document.getElementById('ofiDrfBatchItemsSeed');
        if (batchItemsSeedEl) {
            try {
                const parsed = JSON.parse(batchItemsSeedEl.textContent || '[]');
                if (Array.isArray(parsed)) {
                    parsed.forEach(function (item) {
                        if (!item || !item.course_id) return;
                        const cid = String(item.course_id);
                        selectedBatchIds.add(cid);
                        if (!Array.isArray(batchItemState[cid])) {
                            batchItemState[cid] = [];
                        }
                        batchItemState[cid].push({
                            title: String(item.drfTitle || ''),
                            titleManual: String(item.drfTitle || '').trim() !== '',
                            originator: String(item.originatorName || ''),
                            suggestedOriginator: String(item.suggestedOriginator || ''),
                            description: String(item.descriptionReason || ''),
                        });
                    });
                }
            } catch (_) {
                // ignore
            }
        }
        if (!seedEl) return;
        const parts = String(seedEl.value || '').split(',');
        let courseType = '';
        let collegeId = '';
        let programId = '';
        let semesterId = '';
        let courseId = '';
        let schoolYearId = '';
        if (parts.length >= 6) {
            courseType = parts[0] || '';
            collegeId = parts[1] || '';
            programId = parts[2] || '';
            semesterId = parts[3] || '';
            courseId = parts[4] || '';
            schoolYearId = parts[5] || '';
        } else {
            collegeId = parts[0] || '';
            programId = parts[1] || '';
            semesterId = parts[2] || '';
            courseId = parts[3] || '';
            schoolYearId = parts[4] || '';
        }
        const seedBatchIds = batchSeedEl
            ? String(batchSeedEl.value || '').split(',').map(function (s) { return s.trim(); }).filter(Boolean)
            : [];
        seedBatchIds.forEach(function (cid) { selectedBatchIds.add(cid); });
        const preservedSeedBatchIds = new Set(selectedBatchIds);
        if (!collegeId && !courseType) return;
        seeding = true;
        if (courseTypeSel && courseType) courseTypeSel.value = courseType;
        applyCourseTypeLayout(false);
        if (collegeId) collegeSel.value = collegeId;
        const seedProgIds = progIdsSeedEl
            ? String(progIdsSeedEl.value || '').split(',').map(function (s) { return s.trim(); }).filter(Boolean)
            : [];
        seedProgIds.forEach(function (pid) { selectedProgramIds.add(pid); });
        if (programId && selectedProgramIds.size === 0) selectedProgramIds.add(programId);
        rebuildPrograms(true);
        if (programSel && programId) programSel.value = programId;
        syncMultiProgramUI();
        rebuildSemesters(false);
        if (semesterSel) semesterSel.value = semesterId;
        rebuildSchoolYears(false);
        if (schoolYearSel && schoolYearId) schoolYearSel.value = schoolYearId;
        // Restore seeded batch course selections before rebuilding course checkboxes
        // (applyCourseTypeLayout(false) clears selectedBatchIds internally).
        preservedSeedBatchIds.forEach(function (cid) { selectedBatchIds.add(cid); });
        rebuildCourses(true);
        if (courseSel && courseId) courseSel.value = courseId;
        applyModeUI(currentMode());
        seeding = false;
        syncTitle();
        renderBatchDrfCards();
        if (typeof window.__ofiRefreshDrfSignatories === 'function') {
            window.__ofiRefreshDrfSignatories();
        }
    }

    if (modeSwitch) {
        modeSwitch.addEventListener('click', function (e) {
            const btn = e.target.closest('.ofi-mode-btn');
            if (!btn) return;
            const nextMode = btn.dataset.syllabiMode;
            if (!nextMode || nextMode === currentMode()) return;
            if (nextMode === 'batch' && courseSel && courseSel.value && selectedBatchIds.size === 0) {
                selectedBatchIds.add(String(courseSel.value));
            } else if (nextMode === 'single' && selectedBatchIds.size > 0 && courseSel && !courseSel.value) {
                courseSel.value = [...selectedBatchIds][0];
            }
            applyModeUI(nextMode);
        });
    }

    if (batchSearchEl) {
        batchSearchEl.addEventListener('input', renderBatchCourses);
    }

    if (mcTrigger && mcPanel) {
        mcTrigger.addEventListener('click', function () {
            if (mcTrigger.disabled) return;
            const open = mcPanel.hidden;
            mcPanel.hidden = !open;
            mcTrigger.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
        document.addEventListener('click', function (e) {
            if (mcPicker && !mcPicker.contains(e.target)) {
                mcPanel.hidden = true;
                mcTrigger.setAttribute('aria-expanded', 'false');
            }
        });
    }
    if (mcSelectAllBtn) {
        mcSelectAllBtn.addEventListener('click', function () {
            (catalog.colleges || []).forEach(function (c) { selectedCollegeIds.add(String(c.college_id)); });
            rebuildColleges(true);
            rebuildPrograms(true);
            rebuildSemesters(true);
            rebuildSchoolYears(true);
            rebuildCourses(true);
            syncTitle();
            if (typeof window.__ofiRefreshDrfSignatories === 'function') {
                window.__ofiRefreshDrfSignatories();
            }
        });
    }
    if (mcClearBtn) {
        mcClearBtn.addEventListener('click', function () {
            selectedCollegeIds.clear();
            selectedProgramIds.clear();
            rebuildColleges(true);
            rebuildPrograms(false);
            rebuildSemesters(false);
            rebuildSchoolYears(false);
            rebuildCourses(false);
            syncTitle();
            if (typeof window.__ofiRefreshDrfSignatories === 'function') {
                window.__ofiRefreshDrfSignatories();
            }
        });
    }

    if (mpTrigger && mpPanel) {
        mpTrigger.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            if (mpTrigger.disabled) return;
            const open = mpPanel.hidden;
            mpPanel.hidden = !open;
            mpTrigger.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
        document.addEventListener('click', function (e) {
            if (mpPicker && !mpPicker.contains(e.target)) {
                mpPanel.hidden = true;
                mpTrigger.setAttribute('aria-expanded', 'false');
            }
        });
    }
    if (mpSelectAllBtn) {
        mpSelectAllBtn.addEventListener('click', function () {
            currentCollegePrograms.forEach(function (p) { selectedProgramIds.add(String(p.program_id)); });
            rebuildPrograms(true);
            rebuildSemesters(true);
            rebuildSchoolYears(true);
            rebuildCourses(true);
            syncRecurringSyllabiLockInputs();
            syncTitle();
        });
    }
    if (mpClearBtn) {
        mpClearBtn.addEventListener('click', function () {
            selectedProgramIds.clear();
            rebuildPrograms(true);
            rebuildSemesters(!!recurringSyllabiLock);
            rebuildSchoolYears(!!recurringSyllabiLock);
            rebuildCourses(false);
            syncRecurringSyllabiLockInputs();
            syncTitle();
        });
    }

    if (batchSelectAllBtn) {
        batchSelectAllBtn.addEventListener('click', function () {
            const progIds = activeProgramIds();
            const useTabs = progIds.length > 1 && activeBatchProgramTab;
            const isClear = batchSelectAllBtn.dataset.mode === 'clear';
            currentCourses.forEach(function (c) {
                if (useTabs && String(c._program_id || '') !== activeBatchProgramTab) return;
                const id = String(c.id);
                if (isClear) {
                    selectedBatchIds.delete(id);
                } else if (!isCourseTakenForSelectedYear(id, c._program_id)) {
                    selectedBatchIds.add(id);
                }
            });
            renderBatchCourses();
        });
    }

    if (batchCopyDescBtn) {
        batchCopyDescBtn.addEventListener('click', function () {
            if (!batchDrfCards) return;
            const firstTextarea = batchDrfCards.querySelector('.ofi-batch-drf-card textarea');
            if (!firstTextarea) return;
            const val = firstTextarea.value;
            batchDrfCards.querySelectorAll('.ofi-batch-drf-card').forEach(function (card) {
                const cid = card.dataset.courseId;
                const ta = card.querySelector('textarea');
                if (ta) ta.value = val;
                if (cid && batchItemState[cid]) batchItemState[cid].description = val;
            });
        });
    }

    if (titleInput) {
        titleInput.addEventListener('input', function () {
            if (seeding) return;
            titleManual = String(titleInput.value || '').trim() !== '' && String(titleInput.value || '').trim() !== buildSingleTitle();
        });
    }

    if (courseTypeSel) {
        courseTypeSel.addEventListener('change', function () {
            applyCourseTypeLayout(false);
            rebuildSemesters(false);
            rebuildSchoolYears(false);
            rebuildCourses(false);
            syncTitle();
            if (typeof window.__ofiRefreshDrfSignatories === 'function') {
                window.__ofiRefreshDrfSignatories();
            }
        });
    }

    collegeSel.addEventListener('change', function () {
        syncMultiCollegeUI();
        const isMajor = selectedCourseType() === 'Major';
        if (selectedCourseType()) {
            rebuildPrograms(!isMajor);
            rebuildSemesters(!isMajor);
            rebuildSchoolYears(!isMajor);
            rebuildCourses(!isMajor);
        }
        syncTitle();
        if (typeof window.__ofiRefreshDrfSignatories === 'function') {
            window.__ofiRefreshDrfSignatories();
        }
    });
    if (programSel) programSel.addEventListener('change', function () {
        rebuildSemesters(!!recurringSyllabiLock);
        rebuildSchoolYears(!!recurringSyllabiLock);
        rebuildCourses(false);
        syncRecurringSyllabiLockInputs();
        syncTitle();
    });
    if (semesterSel) semesterSel.addEventListener('change', function () {
        rebuildSchoolYears(false);
        rebuildCourses(false);
        syncTitle();
    });
    if (schoolYearSel) schoolYearSel.addEventListener('change', function () {
        rebuildCourses(false);
        syncTitle();
    });
    const currFilterSel = document.getElementById('ofiDrfCurriculumId');
    const includePhasedEl = document.getElementById('ofiDrfIncludePhasedOut');
    const allowAddFacultyEl = document.getElementById('ofiDrfAllowAdditionalFaculty');
    if (currFilterSel) currFilterSel.addEventListener('change', function () {
        rebuildCourses(false);
        syncTitle();
    });
    if (includePhasedEl) includePhasedEl.addEventListener('change', function () {
        rebuildCourses(false);
        syncTitle();
    });
    if (allowAddFacultyEl) allowAddFacultyEl.addEventListener('change', function () {
        rebuildCourses(true);
        syncTitle();
    });
    if (courseSel) courseSel.addEventListener('change', syncTitle);

    form.addEventListener('submit', function (e) {
        if (!block.hidden && form.classList.contains('is-new-syl-blocked')) {
            e.preventDefault();
            const guardBox = document.getElementById('ofiDrfNewSylGuard');
            if (guardBox) guardBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
            return;
        }
        if (!block.hidden && currentMode() === 'batch' && selectedBatchIds.size < 1) {
            e.preventDefault();
            if (batchWrap) batchWrap.scrollIntoView({ behavior: 'smooth', block: 'center' });
            if (batchCountEl) {
                batchCountEl.textContent = 'Select at least 1 course';
                batchCountEl.classList.add('is-error');
            }
            return;
        }
        if (!block.hidden && currentMode() === 'batch' && batchDrfCards) {
            let dupInput = null;
            let dupName = '';
            let dupCourse = '';
            batchDrfCards.querySelectorAll('.ofi-batch-drf-card').forEach(function (card) {
                const seen = new Set();
                const courseLabel = (card.querySelector('.ofi-batch-drf-course') || {}).textContent || 'this course';
                card.querySelectorAll('input[name$="[originatorName]"]').forEach(function (inp) {
                    inp.style.borderColor = '';
                    const raw = String(inp.value || '').trim();
                    const norm = raw.toLowerCase().replace(/\s+/g, ' ');
                    if (!norm) return;
                    if (seen.has(norm)) {
                        inp.style.borderColor = '#dc2626';
                        if (!dupInput) {
                            dupInput = inp;
                            dupName = raw;
                            dupCourse = courseLabel;
                        }
                    } else {
                        seen.add(norm);
                    }
                });
            });
            if (dupInput) {
                e.preventDefault();
                dupInput.scrollIntoView({ behavior: 'smooth', block: 'center' });
                dupInput.focus();
                if (typeof window.showOfiAlert === 'function') {
                    window.showOfiAlert('Duplicate faculty "' + dupName + '" on ' + dupCourse + '. Each separate DRF for the same course must have a different faculty originator.');
                } else {
                    alert('Duplicate faculty "' + dupName + '" on ' + dupCourse + '. Each separate DRF for the same course must have a different faculty originator.');
                }
            }
        }
    });

    form.querySelectorAll('input[name="docTypeKind"]').forEach(function (radio) {
        radio.addEventListener('change', function () {
            window.__ofiResetDrfTitle();
            window.__ofiSyncSyllabiContext();
        });
    });

    window.__ofiSyncSyllabiContext();
    applySeed();
})();
</script>
