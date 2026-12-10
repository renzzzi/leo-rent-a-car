/**
 * Leo Rent-A-Car – Bookings Operations View Script
 * Handles interactive modal dialogues, live capacity limits, date calculations,
 * quick status transitions, and personalized Customer & Vehicle pickers.
 */

let currentPickerTarget = 'create'; // 'create' or 'edit'
let currentVehicleTypeFilter = 'All';
const selectedVehicleSchedules = { create: [], edit: [] };
const selectedVehicleStatus    = { create: 'Available', edit: 'Available' };

document.addEventListener('DOMContentLoaded', function () {
    // Escape key listener to close active modals
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            closeAllModals();
        }
    });

    // Close modal when clicking on backdrop
    const modalBackdrops = document.querySelectorAll('.modal-backdrop-custom');
    modalBackdrops.forEach(modal => {
        modal.addEventListener('click', function (e) {
            if (e.target === modal) {
                closeAllModals();
            }
        });
    });

    // Pre-set default dates for creation if fields exist and are empty
    initDefaultBookingDates();

    // Live check for bookings reaching End Date & Time
    checkEndedBookingsLive();
    setInterval(checkEndedBookingsLive, 30000);
});

function closeAllModals() {
    const modals = [
        'modal-create-booking',
        'modal-quick-customer',
        'modal-view-booking',
        'modal-edit-booking',
        'modal-delete-booking',
        'modal-status-change',
        'modal-customer-picker',
        'modal-vehicle-picker'
    ];
    modals.forEach(id => {
        const el = document.getElementById(id);
        if (el) el.classList.add('hidden');
    });
}

function initDefaultBookingDates() {
    const startInput = document.getElementById('create_start_date');
    const endInput   = document.getElementById('create_end_date');

    if (startInput && !startInput.value) {
        const now = new Date();
        now.setMinutes(0);
        now.setSeconds(0);
        now.setHours(now.getHours() + 1);

        const endDate = new Date(now);
        endDate.setDate(endDate.getDate() + 2);
        endDate.setHours(18, 0, 0, 0);

        startInput.value = formatDateTimeLocal(now);
        endInput.value   = formatDateTimeLocal(endDate);

        syncDisplayFromHidden('create_start_date');
        syncDisplayFromHidden('create_end_date');

        computeDurationHint('create_start_date', 'create_end_date', 'create_duration_hint');
    }
}

function formatMmDdYyyyInput(el) {
    if (!el) return;
    const digits = el.value.replace(/\D/g, '').slice(0, 8);
    let formatted = digits;
    if (digits.length > 4) {
        formatted = `${digits.slice(0, 2)}/${digits.slice(2, 4)}/${digits.slice(4)}`;
    } else if (digits.length > 2) {
        formatted = `${digits.slice(0, 2)}/${digits.slice(2)}`;
    }
    el.value = formatted;
}

function syncDisplayFromHidden(baseId) {
    const hiddenEl = document.getElementById(baseId);
    const dateEl = document.getElementById(`${baseId}_date_display`);
    const timeEl = document.getElementById(`${baseId}_time_display`);
    if (!hiddenEl || !dateEl || !timeEl) return;

    const val = (hiddenEl.value || '').trim();
    const match = val.match(/^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}:\d{2})/);
    if (match) {
        dateEl.value = `${match[2]}/${match[3]}/${match[1]}`;
        timeEl.value = match[4];
    }
}

function syncHiddenFromDisplay(baseId, mode) {
    const hiddenEl = document.getElementById(baseId);
    const dateEl = document.getElementById(`${baseId}_date_display`);
    const timeEl = document.getElementById(`${baseId}_time_display`);
    if (!hiddenEl || !dateEl || !timeEl) return;

    const m = dateEl.value.trim().match(/^(\d{2})\/(\d{2})\/(\d{4})$/);
    if (!m) {
        hiddenEl.value = '';
        dateEl.setCustomValidity('Please enter date as mm/dd/yyyy');
        return;
    }

    const month = parseInt(m[1], 10);
    const day = parseInt(m[2], 10);
    const year = parseInt(m[3], 10);
    const testDate = new Date(year, month - 1, day);
    if (
        month < 1 || month > 12 ||
        day < 1 || day > 31 ||
        testDate.getFullYear() !== year ||
        testDate.getMonth() !== month - 1 ||
        testDate.getDate() !== day
    ) {
        hiddenEl.value = '';
        dateEl.setCustomValidity('Invalid calendar date (use mm/dd/yyyy)');
        return;
    }

    dateEl.setCustomValidity('');
    const timeVal = (timeEl.value && /^\d{2}:\d{2}$/.test(timeEl.value)) ? timeEl.value : '08:00';
    hiddenEl.value = `${m[3]}-${m[1]}-${m[2]}T${timeVal}`;

    if (mode === 'create') {
        computeDurationHint('create_start_date', 'create_end_date', 'create_duration_hint');
    }
    if (mode) {
        checkVehicleScheduleConflict(mode);
    }
}

function formatDateTimeLocal(date) {
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');
    const hours = String(date.getHours()).padStart(2, '0');
    const minutes = String(date.getMinutes()).padStart(2, '0');
    return `${year}-${month}-${day}T${hours}:${minutes}`;
}

// =========================================================================
// 1. Create Booking Modal
// =========================================================================
function openCreateBookingModal() {
    const modal = document.getElementById('modal-create-booking');
    if (modal) {
        modal.classList.remove('hidden');
        initDefaultBookingDates();
        // Default initial status radio to Confirmed if none selected
        selectStatusRadio('create', 'Confirmed');
    }
}

function closeCreateBookingModal() {
    const modal = document.getElementById('modal-create-booking');
    if (modal) modal.classList.add('hidden');
}

// =========================================================================
// 2. Quick Customer Modal
// =========================================================================
function openQuickCustomerModal() {
    const modal = document.getElementById('modal-quick-customer');
    if (modal) modal.classList.remove('hidden');
}

function closeQuickCustomerModal() {
    const modal = document.getElementById('modal-quick-customer');
    if (modal) modal.classList.add('hidden');
}

// =========================================================================
// 3. View Booking Details Modal
// =========================================================================
function viewBookingDetails(b) {
    if (!b) return;

    document.getElementById('view-ref').textContent = b.booking_reference || '-';
    document.getElementById('view-customer').textContent = b.customer_name || '-';
    document.getElementById('view-customer-phone').textContent = b.customer_phone ? ('Phone: ' + b.customer_phone) : '';
    document.getElementById('view-customer-email').textContent = b.customer_email || 'No email registered';

    document.getElementById('view-vehicle').textContent = b.vehicle_name || '-';
    document.getElementById('view-vehicle-plate').textContent = 'Plate: ' + (b.vehicle_plate || '-');
    document.getElementById('view-vehicle-meta').textContent = (b.vehicle_type || '') + ' • Capacity: ' + (b.vehicle_seating_capacity || '-') + ' pax';

    document.getElementById('view-destination').textContent = b.destination || '-';
    document.getElementById('view-start').textContent = formatPrettyDate(b.start_date);
    document.getElementById('view-end').textContent = formatPrettyDate(b.end_date);
    document.getElementById('view-duration').textContent = b.duration_text || '-';
    document.getElementById('view-passengers').textContent = (b.number_of_passengers || 1) + ' Passengers';
    document.getElementById('view-driver').textContent = b.driver_name || 'Self-Drive';
    document.getElementById('view-amount').textContent = b.formatted_amount || '₱ 0.00';
    document.getElementById('view-creator').textContent = b.created_by_username || 'Staff';
    document.getElementById('view-created-at').textContent = 'Logged: ' + formatPrettyDate(b.created_at);

    const carPhotoEl = document.getElementById('view-booking-car-photo');
    if (carPhotoEl) {
        carPhotoEl.src = b.vehicle_image || 'assets/images/cars/fortuner.jpg';
    }

    // Render Status Badge
    const badgeContainer = document.getElementById('view-status-badge');
    if (badgeContainer && b.status_badge) {
        badgeContainer.innerHTML = `
            <span class="inline-flex items-center gap-1.5 px-3 py-1 text-xs font-semibold border rounded-full ${b.status_badge.bg} ${b.status_badge.text} ${b.status_badge.border}">
                <span class="w-2 h-2 rounded-full ${b.status_badge.dot}"></span>
                <span>${b.booking_status}</span>
            </span>
        `;
    }

    const modal = document.getElementById('modal-view-booking');
    if (modal) modal.classList.remove('hidden');
}

function closeViewBookingModal() {
    const modal = document.getElementById('modal-view-booking');
    if (modal) modal.classList.add('hidden');
}

// =========================================================================
// 4. Edit Booking Modal
// =========================================================================
function openEditBookingModal(b) {
    if (!b) return;

    document.getElementById('edit_booking_id').value = b.booking_id;
    document.getElementById('edit-ref-display').textContent = '(' + b.booking_reference + ')';

    // Populate Personalized Customer
    const initials = (b.customer_name || 'CL')
        .split(' ')
        .map(w => w[0])
        .slice(0, 2)
        .join('')
        .toUpperCase();

    applyCustomerSelection('edit', {
        id: b.customer_id,
        name: b.customer_name,
        phone: b.customer_phone || '',
        email: b.customer_email || '',
        vip: !!b.customer_is_vip,
        initials: initials
    });

    // Populate Personalized Vehicle from picker card if available (carries live schedules & rate note)
    const cardEl = document.querySelector(`.vehicle-card-item[data-id="${b.vehicle_id}"]`);
    let schedules = [];
    if (cardEl) {
        try {
            schedules = JSON.parse(cardEl.getAttribute('data-schedules') || '[]');
        } catch (e) {
            schedules = [];
        }
    }

    if (b.start_date) {
        document.getElementById('edit_start_date').value = b.start_date.replace(' ', 'T').substring(0, 16);
        syncDisplayFromHidden('edit_start_date');
    }
    if (b.end_date) {
        document.getElementById('edit_end_date').value = b.end_date.replace(' ', 'T').substring(0, 16);
        syncDisplayFromHidden('edit_end_date');
    }

    applyVehicleSelection('edit', {
        id: b.vehicle_id,
        name: b.vehicle_name,
        plate: b.vehicle_plate || '',
        type: b.vehicle_type || 'Car',
        capacity: b.vehicle_seating_capacity || 4,
        status: b.vehicle_status || 'Assigned',
        image: b.vehicle_image || 'assets/images/cars/fortuner.jpg',
        rateNote: b.vehicle_rate_note || (cardEl ? cardEl.getAttribute('data-rate-note') : ''),
        schedules: schedules
    });

    setSelectValue('edit_driver_id', b.driver_id || '');

    document.getElementById('edit_destination').value = b.destination || '';
    document.getElementById('edit_passengers').value  = b.number_of_passengers || 1;

    document.getElementById('edit_amount').value = b.booking_amount || 0;

    // Select Status Radio
    selectStatusRadio('edit', b.booking_status || 'Pending');

    const modal = document.getElementById('modal-edit-booking');
    if (modal) modal.classList.remove('hidden');
}

function closeEditBookingModal() {
    const modal = document.getElementById('modal-edit-booking');
    if (modal) modal.classList.add('hidden');
}

function setSelectValue(selectId, val) {
    const el = document.getElementById(selectId);
    if (el) {
        el.value = val;
    }
}

// =========================================================================
// 5. Delete Booking Modal
// =========================================================================
function openDeleteBookingModal(bookingId, reference) {
    document.getElementById('delete_booking_id').value = bookingId;
    document.getElementById('delete-ref-display').textContent = reference;

    const modal = document.getElementById('modal-delete-booking');
    if (modal) modal.classList.remove('hidden');
}

function closeDeleteBookingModal() {
    const modal = document.getElementById('modal-delete-booking');
    if (modal) modal.classList.add('hidden');
}

// =========================================================================
// 6. Quick Status Changer Modal
// =========================================================================
function promptStatusChange(bookingId, currentStatus, reference) {
    document.getElementById('status_booking_id').value = bookingId;
    document.getElementById('status_ref_display').textContent = reference;
    setSelectValue('status_select_value', currentStatus);

    const modal = document.getElementById('modal-status-change');
    if (modal) modal.classList.remove('hidden');
}

function closeStatusModal() {
    const modal = document.getElementById('modal-status-change');
    if (modal) modal.classList.add('hidden');
}

// =========================================================================
// 7. Personalized Customer Picker Operations
// =========================================================================
function openCustomerPickerModal(targetMode) {
    currentPickerTarget = targetMode || 'create';

    const searchInput = document.getElementById('customer_picker_search');
    if (searchInput) searchInput.value = '';

    filterCustomerPicker();

    const modal = document.getElementById('modal-customer-picker');
    if (modal) {
        modal.classList.remove('hidden');
        if (searchInput) setTimeout(() => searchInput.focus(), 50);
    }
}

function closeCustomerPickerModal() {
    const modal = document.getElementById('modal-customer-picker');
    if (modal) modal.classList.add('hidden');
}

function filterCustomerPicker() {
    const input = document.getElementById('customer_picker_search');
    const query = input ? input.value.trim().toLowerCase() : '';
    const items = document.querySelectorAll('.customer-card-item');
    const noResults = document.getElementById('customer_picker_no_results');
    const countEl = document.getElementById('customer_picker_count');

    let visibleCount = 0;

    items.forEach(item => {
        const searchText = (item.getAttribute('data-search') || '').toLowerCase();
        const matches = !query || searchText.includes(query);

        if (matches) {
            item.classList.remove('hidden');
            visibleCount++;
        } else {
            item.classList.add('hidden');
        }
    });

    if (noResults) {
        if (visibleCount === 0) {
            noResults.classList.remove('hidden');
        } else {
            noResults.classList.add('hidden');
        }
    }

    if (countEl) {
        countEl.textContent = `${visibleCount} customer${visibleCount === 1 ? '' : 's'}`;
    }
}

function selectCustomerFromCard(cardEl) {
    if (!cardEl) return;

    const data = {
        id: cardEl.getAttribute('data-id'),
        name: cardEl.getAttribute('data-name'),
        phone: cardEl.getAttribute('data-phone'),
        email: cardEl.getAttribute('data-email'),
        vip: cardEl.getAttribute('data-vip') === '1',
        initials: cardEl.getAttribute('data-initials') || '--'
    };

    applyCustomerSelection(currentPickerTarget, data);
    closeCustomerPickerModal();
}

function applyCustomerSelection(mode, cust) {
    const idInput = document.getElementById(`${mode}_customer_id`);
    if (idInput) idInput.value = cust.id;

    const avatarEl = document.getElementById(`${mode}_cust_avatar`);
    if (avatarEl) avatarEl.textContent = cust.initials || '--';

    const nameEl = document.getElementById(`${mode}_cust_name`);
    if (nameEl) nameEl.textContent = cust.name;

    const phoneEl = document.getElementById(`${mode}_cust_phone`);
    if (phoneEl) phoneEl.textContent = cust.phone || 'No phone';

    const emailEl = document.getElementById(`${mode}_cust_email`);
    if (emailEl) emailEl.textContent = cust.email || 'No email';

    const vipBadge = document.getElementById(`${mode}_cust_vip_badge`);
    if (vipBadge) {
        if (cust.vip) {
            vipBadge.innerHTML = '<span class="px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider bg-amber-50 text-amber-700 border border-amber-200/80 rounded-md">VIP</span>';
        } else {
            vipBadge.innerHTML = '';
        }
    }

    const emptyState = document.getElementById(`${mode}_customer_empty_state`);
    const cardState  = document.getElementById(`${mode}_customer_selected_card`);

    if (emptyState) emptyState.classList.add('hidden');
    if (cardState) cardState.classList.remove('hidden');
}

function clearCustomerSelection(mode) {
    const idInput = document.getElementById(`${mode}_customer_id`);
    if (idInput) idInput.value = '';

    const emptyState = document.getElementById(`${mode}_customer_empty_state`);
    const cardState  = document.getElementById(`${mode}_customer_selected_card`);

    if (emptyState) emptyState.classList.remove('hidden');
    if (cardState) cardState.classList.add('hidden');
}

// =========================================================================
// 8. Personalized Vehicle Picker Operations
// =========================================================================
function openVehiclePickerModal(targetMode) {
    currentPickerTarget = targetMode || 'create';

    const searchInput = document.getElementById('vehicle_picker_search');
    if (searchInput) searchInput.value = '';

    // Reset category filter chip to 'All'
    currentVehicleTypeFilter = 'All';
    document.querySelectorAll('.vehicle-filter-chip').forEach(btn => {
        if (btn.textContent.trim() === 'All') {
            btn.className = 'vehicle-filter-chip px-3 py-1.5 text-xs font-semibold rounded-lg bg-red-600 text-white shadow-xs transition-colors';
        } else {
            btn.className = 'vehicle-filter-chip px-3 py-1.5 text-xs font-medium rounded-lg bg-slate-100 text-slate-600 hover:bg-slate-200 transition-colors';
        }
    });

    refreshVehiclePickerAvailability(currentPickerTarget);
    filterVehiclePicker();

    const modal = document.getElementById('modal-vehicle-picker');
    if (modal) {
        modal.classList.remove('hidden');
        if (searchInput) setTimeout(() => searchInput.focus(), 50);
    }
}

function closeVehiclePickerModal() {
    const modal = document.getElementById('modal-vehicle-picker');
    if (modal) modal.classList.add('hidden');
}

function filterVehiclePickerByType(type, btnEl) {
    currentVehicleTypeFilter = type;

    document.querySelectorAll('.vehicle-filter-chip').forEach(btn => {
        btn.className = 'vehicle-filter-chip px-3 py-1.5 text-xs font-medium rounded-lg bg-slate-100 text-slate-600 hover:bg-slate-200 transition-colors';
    });

    if (btnEl) {
        btnEl.className = 'vehicle-filter-chip px-3 py-1.5 text-xs font-semibold rounded-lg bg-red-600 text-white shadow-xs transition-colors';
    }

    filterVehiclePicker();
}

function filterVehiclePicker() {
    const input = document.getElementById('vehicle_picker_search');
    const query = input ? input.value.trim().toLowerCase() : '';
    const items = document.querySelectorAll('.vehicle-card-item');
    const noResults = document.getElementById('vehicle_picker_no_results');
    const countEl = document.getElementById('vehicle_picker_count');

    let visibleCount = 0;

    items.forEach(item => {
        const itemType   = (item.getAttribute('data-type') || '').trim();
        const searchText = (item.getAttribute('data-search') || '').toLowerCase();

        const typeMatches = (currentVehicleTypeFilter === 'All') || (itemType.toLowerCase() === currentVehicleTypeFilter.toLowerCase());
        const queryMatches = !query || searchText.includes(query);

        if (typeMatches && queryMatches) {
            item.classList.remove('hidden');
            visibleCount++;
        } else {
            item.classList.add('hidden');
        }
    });

    if (noResults) {
        if (visibleCount === 0) {
            noResults.classList.remove('hidden');
        } else {
            noResults.classList.add('hidden');
        }
    }

    if (countEl) {
        countEl.textContent = `${visibleCount} vehicle${visibleCount === 1 ? '' : 's'}`;
    }
}

function selectVehicleFromCard(cardEl) {
    if (!cardEl) return;

    let schedules = [];
    try {
        schedules = JSON.parse(cardEl.getAttribute('data-schedules') || '[]');
    } catch (e) {
        schedules = [];
    }

    const data = {
        id: cardEl.getAttribute('data-id'),
        name: cardEl.getAttribute('data-name'),
        plate: cardEl.getAttribute('data-plate'),
        type: cardEl.getAttribute('data-veh-type'),
        capacity: cardEl.getAttribute('data-capacity'),
        status: cardEl.getAttribute('data-status'),
        image: cardEl.getAttribute('data-image') || 'assets/images/cars/fortuner.jpg',
        rateNote: cardEl.getAttribute('data-rate-note') || '',
        schedules: schedules
    };

    applyVehicleSelection(currentPickerTarget, data);
    closeVehiclePickerModal();
}

function applyVehicleSelection(mode, veh) {
    const idInput = document.getElementById(`${mode}_vehicle_id`);
    if (idInput) idInput.value = veh.id;

    const nameEl = document.getElementById(`${mode}_veh_name`);
    if (nameEl) nameEl.textContent = veh.name;

    const plateEl = document.getElementById(`${mode}_veh_plate`);
    if (plateEl) plateEl.textContent = veh.plate;

    const typeEl = document.getElementById(`${mode}_veh_type`);
    if (typeEl) typeEl.textContent = veh.type;

    const capacityEl = document.getElementById(`${mode}_veh_capacity`);
    if (capacityEl) capacityEl.textContent = veh.capacity;

    const photoEl = document.getElementById(`${mode}_veh_photo`);
    if (photoEl) photoEl.src = veh.image || 'assets/images/cars/fortuner.jpg';

    const iconEl = document.getElementById(`${mode}_veh_icon`);
    if (iconEl) iconEl.textContent = (veh.type || 'CAR').toUpperCase();

    const statusEl = document.getElementById(`${mode}_veh_status`);
    if (statusEl) statusEl.textContent = veh.status || 'Available';

    const rateNoteEl = document.getElementById(`${mode}_veh_rate_note`);
    if (rateNoteEl) {
        if (veh.rateNote) {
            rateNoteEl.textContent = `Suggested Rate: ${veh.rateNote}`;
            rateNoteEl.classList.remove('hidden');
        } else {
            rateNoteEl.classList.add('hidden');
        }
    }

    selectedVehicleSchedules[mode] = Array.isArray(veh.schedules) ? veh.schedules : [];
    selectedVehicleStatus[mode]    = veh.status || 'Available';

    // Update capacity constraints on passenger field
    const paxInput = document.getElementById(`${mode}_passengers`);
    const hintEl   = document.getElementById(mode === 'create' ? 'vehicle_capacity_hint' : 'edit_vehicle_capacity_hint');

    if (veh.capacity) {
        if (hintEl) {
            hintEl.textContent = `Vehicle maximum seating capacity: ${veh.capacity} passengers`;
            hintEl.classList.remove('text-red-500');
            hintEl.classList.add('text-slate-500');
        }
        if (paxInput) {
            paxInput.max = veh.capacity;
            if (parseInt(paxInput.value, 10) > parseInt(veh.capacity, 10)) {
                paxInput.value = veh.capacity;
            }
        }
    }

    const emptyState = document.getElementById(`${mode}_vehicle_empty_state`);
    const cardState  = document.getElementById(`${mode}_vehicle_selected_card`);

    if (emptyState) emptyState.classList.add('hidden');
    if (cardState) cardState.classList.remove('hidden');

    checkVehicleScheduleConflict(mode);
}

function clearVehicleSelection(mode) {
    const idInput = document.getElementById(`${mode}_vehicle_id`);
    if (idInput) idInput.value = '';

    selectedVehicleSchedules[mode] = [];
    selectedVehicleStatus[mode]    = 'Available';

    const emptyState = document.getElementById(`${mode}_vehicle_empty_state`);
    const cardState  = document.getElementById(`${mode}_vehicle_selected_card`);

    if (emptyState) emptyState.classList.remove('hidden');
    if (cardState) cardState.classList.add('hidden');

    const hintEl = document.getElementById(mode === 'create' ? 'vehicle_capacity_hint' : 'edit_vehicle_capacity_hint');
    if (hintEl) hintEl.textContent = '';

    const schedBox = document.getElementById(`${mode}_schedule_status_box`);
    if (schedBox) {
        schedBox.innerHTML = '';
        schedBox.classList.add('hidden');
    }

    setBookingSubmitBlocked(mode, false);
}

// =========================================================================
// 8B. Schedule Conflict Detection & Next Available Date Calculator
// =========================================================================
function addDaysYmd(ymd, days) {
    const parts = ymd.split('-').map(Number);
    const dt = new Date(parts[0], parts[1] - 1, parts[2]);
    dt.setDate(dt.getDate() + days);
    const y = dt.getFullYear();
    const m = String(dt.getMonth() + 1).padStart(2, '0');
    const d = String(dt.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
}

function formatReadableYmd(ymd) {
    if (!ymd) return '-';
    const parts = ymd.split('-').map(Number);
    if (parts.length !== 3) return ymd;
    const m = String(parts[1]).padStart(2, '0');
    const d = String(parts[2]).padStart(2, '0');
    const y = String(parts[0]);
    return `${m}/${d}/${y}`;
}

function findScheduleConflicts(schedules, reqStartDay, reqEndDay, excludeBookingId) {
    if (!reqStartDay || !reqEndDay) return [];
    return (schedules || []).filter(sc => {
        if (excludeBookingId && sc.booking_id && String(sc.booking_id) === String(excludeBookingId)) {
            return false;
        }
        return reqStartDay <= sc.end_day && reqEndDay >= sc.start_day;
    });
}

function computeNextAvailableYmd(schedules, fromDay, excludeBookingId) {
    let candidate = fromDay;
    let changed = true;
    let guard = 0;
    while (changed && guard < 365) {
        changed = false;
        guard++;
        for (const sc of (schedules || [])) {
            if (excludeBookingId && sc.booking_id && String(sc.booking_id) === String(excludeBookingId)) {
                continue;
            }
            if (sc.start_day <= candidate && candidate <= sc.end_day) {
                candidate = addDaysYmd(sc.end_day, 1);
                changed = true;
            }
        }
    }
    return candidate;
}

function refreshVehiclePickerAvailability(mode) {
    const startVal = document.getElementById(`${mode}_start_date`)?.value || '';
    const endVal   = document.getElementById(`${mode}_end_date`)?.value || '';
    const reqStartDay = startVal ? startVal.substring(0, 10) : '';
    const reqEndDay   = endVal ? endVal.substring(0, 10) : '';
    const excludeId   = mode === 'edit' ? (document.getElementById('edit_booking_id')?.value || null) : null;

    document.querySelectorAll('.vehicle-card-item').forEach(cardEl => {
        const pillEl = cardEl.querySelector('.picker-availability-pill');
        const btnEl  = cardEl.querySelector('.picker-select-btn');
        if (!pillEl) return;

        const vehStatus = cardEl.getAttribute('data-status') || 'Available';
        let schedules = [];
        try {
            schedules = JSON.parse(cardEl.getAttribute('data-schedules') || '[]');
        } catch (e) {
            schedules = [];
        }

        if (vehStatus === 'Inactive') {
            pillEl.innerHTML = '<span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-500">Inactive</span>';
            return;
        }

        if (reqStartDay && reqEndDay && reqEndDay >= reqStartDay) {
            const conflicts = findScheduleConflicts(schedules, reqStartDay, reqEndDay, excludeId);
            if (conflicts.length > 0) {
                let maxEnd = conflicts[0].end_day;
                conflicts.forEach(c => { if (c.end_day > maxEnd) maxEnd = c.end_day; });
                const nextAvail = computeNextAvailableYmd(schedules, addDaysYmd(maxEnd, 1), excludeId);
                pillEl.innerHTML = `<span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-red-50 text-red-700 border border-red-200">Conflict &bull; Next: ${formatReadableYmd(nextAvail)}</span>`;
                if (btnEl) {
                    btnEl.textContent = 'Select (Conflict)';
                    btnEl.className = 'picker-select-btn px-3.5 py-2 text-xs font-semibold text-red-700 bg-red-50 border border-red-200 rounded-lg transition-all';
                }
            } else {
                pillEl.innerHTML = '<span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">Available for Dates</span>';
                if (btnEl) {
                    btnEl.textContent = 'Select Unit';
                    btnEl.className = 'picker-select-btn px-4 py-2 text-xs font-semibold text-slate-700 bg-slate-100 group-hover:bg-red-600 group-hover:text-white border border-slate-200 group-hover:border-red-600 rounded-lg shadow-2xs transition-all';
                }
            }
        } else {
            pillEl.innerHTML = '';
        }
    });
}

function checkVehicleScheduleConflict(mode) {
    const schedBox = document.getElementById(`${mode}_schedule_status_box`);
    const vehId    = document.getElementById(`${mode}_vehicle_id`)?.value;
    if (!schedBox || !vehId) {
        if (schedBox) schedBox.classList.add('hidden');
        setBookingSubmitBlocked(mode, false);
        return;
    }

    const startVal    = document.getElementById(`${mode}_start_date`)?.value || '';
    const endVal      = document.getElementById(`${mode}_end_date`)?.value || '';
    const reqStartDay = startVal ? startVal.substring(0, 10) : '';
    const reqEndDay   = endVal ? endVal.substring(0, 10) : '';
    const excludeId   = mode === 'edit' ? (document.getElementById('edit_booking_id')?.value || null) : null;
    const schedules   = selectedVehicleSchedules[mode] || [];
    const vehStatus   = selectedVehicleStatus[mode] || 'Available';

    if (vehStatus === 'Inactive') {
        schedBox.className = 'mt-2 p-3 rounded-xl border border-red-200 bg-red-50 text-red-800 text-xs';
        schedBox.innerHTML = '<strong>Vehicle Inactive:</strong> This unit is currently grounded and cannot be booked.';
        setBookingSubmitBlocked(mode, true);
        return;
    }

    const conflicts = (reqStartDay && reqEndDay && reqEndDay >= reqStartDay)
        ? findScheduleConflicts(schedules, reqStartDay, reqEndDay, excludeId)
        : [];

    const pillsHtml = schedules.length > 0
        ? schedules.map(sc => {
            const cls = sc.kind === 'maintenance'
                ? 'bg-amber-50 text-amber-800 border-amber-200'
                : 'bg-white text-slate-700 border-slate-200';
            return `<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md border text-[10px] font-semibold ${cls}">${sc.status_badge_label}: <span class="font-mono">${sc.date_range_fmt}</span></span>`;
        }).join(' ')
        : '<span class="text-[11px] text-emerald-700 font-medium">No upcoming rental or maintenance schedules.</span>';

    if (conflicts.length > 0) {
        let maxEnd = conflicts[0].end_day;
        conflicts.forEach(c => { if (c.end_day > maxEnd) maxEnd = c.end_day; });
        const nextAvailDay = computeNextAvailableYmd(schedules, addDaysYmd(maxEnd, 1), excludeId);
        const firstC = conflicts[0];

        schedBox.className = 'mt-2 p-3.5 rounded-xl border border-red-200 bg-red-50/90 text-red-800 text-xs space-y-2';
        schedBox.innerHTML = `
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                <div>
                    <div class="font-bold text-red-700">Schedule Conflict Detected (${firstC.status_badge_label}: ${firstC.date_range_fmt})</div>
                    <div class="text-[11px] text-red-600 mt-0.5">
                        This vehicle cannot be booked for the overlapping dates. Next available booking date: <strong>${formatReadableYmd(nextAvailDay)}</strong>.
                    </div>
                </div>
                <button
                    type="button"
                    onclick="applyNextAvailableDate('${mode}', '${nextAvailDay}')"
                    class="px-3 py-1.5 bg-red-600 hover:bg-red-700 text-white text-[11px] font-semibold rounded-lg shadow-2xs shrink-0 cursor-pointer"
                >
                    Use ${formatReadableYmd(nextAvailDay)}
                </button>
            </div>
            <div class="pt-2 border-t border-red-200/70 flex flex-wrap gap-1.5 items-center">
                <span class="text-[10px] font-bold uppercase text-red-500 mr-1">Schedules:</span>
                ${pillsHtml}
            </div>
        `;
        setBookingSubmitBlocked(mode, true);
    } else {
        schedBox.className = 'mt-2 p-3 rounded-xl border border-emerald-200/80 bg-emerald-50/60 text-slate-700 text-xs space-y-1.5';
        schedBox.innerHTML = `
            <div class="flex items-center justify-between">
                <span class="font-bold text-emerald-700 text-[11px]">Available for Selected Dates</span>
                <span class="text-[10px] font-semibold text-slate-500">${schedules.length} scheduled item(s)</span>
            </div>
            <div class="flex flex-wrap gap-1.5 items-center">${pillsHtml}</div>
        `;
        setBookingSubmitBlocked(mode, false);
    }
}

function applyNextAvailableDate(mode, nextDay) {
    const startEl = document.getElementById(`${mode}_start_date`);
    const endEl   = document.getElementById(`${mode}_end_date`);
    if (!startEl || !endEl) return;

    const newEndDay = addDaysYmd(nextDay, 1);
    startEl.value = `${nextDay}T08:00`;
    endEl.value   = `${newEndDay}T18:00`;
    syncDisplayFromHidden(`${mode}_start_date`);
    syncDisplayFromHidden(`${mode}_end_date`);

    if (mode === 'create') {
        computeDurationHint('create_start_date', 'create_end_date', 'create_duration_hint');
    }
    checkVehicleScheduleConflict(mode);
}

function setBookingSubmitBlocked(mode, blocked) {
    const btn = document.getElementById(`${mode}_booking_submit_btn`);
    if (!btn) return;
    btn.disabled = !!blocked;
    if (blocked) {
        btn.classList.add('opacity-50', 'cursor-not-allowed');
    } else {
        btn.classList.remove('opacity-50', 'cursor-not-allowed');
    }
}

// =========================================================================
// 9. Status Radio Card Selection
// =========================================================================
function selectStatusRadio(mode, status) {
    const formId = `form-${mode}-booking`;
    const form = document.getElementById(formId);
    if (!form) return;

    const radios = form.querySelectorAll('input[type="radio"][name="booking_status"]');

    radios.forEach(radio => {
        const isMatch = (radio.value === status);
        radio.checked = isMatch;

        const label = radio.closest('label');
        if (!label) return;

        if (isMatch) {
            // Apply distinctive border & background per status with rounded-xl soft modern styling
            switch (status) {
                case 'Confirmed':
                    label.className = 'flex items-center gap-2.5 p-2.5 border-2 border-blue-400 bg-blue-50/60 rounded-xl cursor-pointer transition-all status-radio-card';
                    break;
                case 'Pending':
                    label.className = 'flex items-center gap-2.5 p-2.5 border-2 border-amber-400 bg-amber-50/60 rounded-xl cursor-pointer transition-all status-radio-card';
                    break;
                case 'Ongoing':
                    label.className = 'flex items-center gap-2.5 p-2.5 border-2 border-emerald-400 bg-emerald-50/60 rounded-xl cursor-pointer transition-all status-radio-card';
                    break;
                case 'Completed':
                    label.className = 'flex items-center gap-2.5 p-2.5 border-2 border-slate-400 bg-slate-100 rounded-xl cursor-pointer transition-all status-radio-card';
                    break;
                case 'Cancelled':
                    label.className = 'flex items-center gap-2.5 p-2.5 border-2 border-red-400 bg-red-50/60 rounded-xl cursor-pointer transition-all status-radio-card';
                    break;
                default:
                    label.className = 'flex items-center gap-2.5 p-2.5 border-2 border-slate-400 bg-slate-50 rounded-xl cursor-pointer transition-all status-radio-card';
            }
        } else {
            label.className = 'flex items-center gap-2.5 p-2.5 border border-slate-200 bg-white rounded-xl cursor-pointer transition-all hover:bg-slate-50 status-radio-card';
        }
    });
}

// =========================================================================
// 10. Dynamic Helper Functions
// =========================================================================
function computeDurationHint(startId, endId, hintId) {
    const startVal = document.getElementById(startId)?.value;
    const endVal   = document.getElementById(endId)?.value;
    const hintEl   = document.getElementById(hintId);

    if (!startVal || !endVal || !hintEl) return;

    const d1 = new Date(startVal);
    const d2 = new Date(endVal);

    if (d2 <= d1) {
        hintEl.innerHTML = '<span class="text-red-600 font-bold">&bull; Warning: End date & time must be strictly after the start date & time.</span>';
        return;
    }

    const diffMs = d2 - d1;
    const diffHours = Math.floor(diffMs / (1000 * 60 * 60));
    const days = Math.floor(diffHours / 24);
    const remainingHours = diffHours % 24;

    let text = 'Estimated rental duration: ';
    if (days > 0) {
        text += `${days} day${days > 1 ? 's' : ''}`;
    }
    if (remainingHours > 0) {
        text += `${days > 0 ? ', ' : ''}${remainingHours} hour${remainingHours > 1 ? 's' : ''}`;
    }

    hintEl.innerHTML = `<span class="text-slate-600 font-bold">&bull; ${text}</span>`;
}

function formatPrettyDate(dateStr) {
    if (!dateStr) return '-';
    try {
        const d = new Date(dateStr.replace(' ', 'T'));
        const mm = String(d.getMonth() + 1).padStart(2, '0');
        const dd = String(d.getDate()).padStart(2, '0');
        const yyyy = d.getFullYear();
        const timePart = d.toLocaleTimeString('en-US', {
            hour: 'numeric',
            minute: '2-digit',
            hour12: true
        });
        return `${mm}/${dd}/${yyyy} ${timePart}`;
    } catch (e) {
        return dateStr;
    }
}

// =========================================================================
// 11. Live Ended-Booking Detection (Light Orange Tile & Notification)
// =========================================================================
function checkEndedBookingsLive() {
    const tiles = document.querySelectorAll('.booking-card-tile');
    if (!tiles.length) return;

    const now = new Date();
    const newlyEnded = [];

    tiles.forEach(tile => {
        const status = tile.getAttribute('data-booking-status') || '';
        const endStr = tile.getAttribute('data-end-date') || '';
        if (!endStr || !['Ongoing', 'Confirmed', 'Pending'].includes(status)) return;

        const endDt = new Date(endStr.replace(' ', 'T'));
        if (isNaN(endDt.getTime()) || endDt > now) return;

        // Turn tile light orange if not already styled
        if (!tile.classList.contains('bg-orange-50')) {
            tile.classList.remove('bg-white', 'border-slate-200/60');
            tile.classList.add('bg-orange-50', 'border-orange-300', 'ring-1', 'ring-orange-200');
        }

        const id    = tile.getAttribute('data-booking-id');
        const ref   = tile.getAttribute('data-booking-ref') || '';
        const veh   = tile.getAttribute('data-vehicle-label') || '';

        if (!tile.querySelector('.booking-ended-notice')) {
            const bodyTop = tile.querySelector('.pt-3 > div:first-child');
            if (bodyTop) {
                const notice = document.createElement('div');
                notice.className = 'booking-ended-notice mb-2.5 p-2 rounded-xl bg-orange-100/90 border border-orange-200 flex items-center justify-between gap-2';
                notice.innerHTML = `
                    <span class="text-[10px] font-bold text-orange-900 leading-tight">Ended &bull; Return car &amp; complete</span>
                    <form method="POST" action="index.php?view=bookings" class="shrink-0">
                        <input type="hidden" name="action" value="update_status">
                        <input type="hidden" name="booking_id" value="${id}">
                        <input type="hidden" name="booking_status" value="Completed">
                        <button type="submit" class="px-2 py-1 bg-orange-600 hover:bg-orange-700 text-white text-[10px] font-semibold rounded-lg cursor-pointer">
                            Complete
                        </button>
                    </form>
                `;
                bodyTop.appendChild(notice);
            }
            newlyEnded.push({ id, ref, veh, endPretty: formatPrettyDate(endStr) });
        }
    });

    const banner = document.getElementById('ended-bookings-banner');
    if (banner && newlyEnded.length > 0 && banner.classList.contains('hidden')) {
        banner.classList.remove('hidden');
        banner.innerHTML = `
            <div class="flex items-start gap-2.5">
                <div class="w-8 h-8 rounded-xl bg-orange-100 text-orange-600 border border-orange-200 flex items-center justify-center shrink-0 mt-0.5">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                </div>
                <div>
                    <div class="text-xs font-extrabold text-orange-900">
                        Booking End Time Reached &bull; Vehicle Return Due (${newlyEnded.length})
                    </div>
                    <p class="text-[11px] text-orange-800 mt-0.5">
                        ${newlyEnded.map(x => `<strong>${x.ref}</strong> (${x.veh}, ended ${x.endPretty})`).join(', ')} — the car must already be returned; please set the booking as <strong>Completed</strong>.
                    </p>
                </div>
            </div>
        `;
    }
}

// =========================================================================
// SMALL CALENDAR DATE PICKER POPOVER (mm/dd/yyyy)
// =========================================================================
const bookingDatePickerState = {
    baseId: null,
    mode: null,
    year: new Date().getFullYear(),
    month: new Date().getMonth(),
    selectedYmd: null,
    triggerEl: null
};

function openBookingDatePicker(baseId, mode, triggerEl) {
    const pop = document.getElementById('booking_date_picker_popover');
    if (!pop) return;
    if (pop.parentElement !== document.body) {
        document.body.appendChild(pop);
    }

    if (!pop.classList.contains('hidden') && bookingDatePickerState.baseId === baseId) {
        closeBookingDatePicker();
        return;
    }

    const hiddenEl = document.getElementById(baseId);
    const val = (hiddenEl?.value || '').trim();
    const m = val.match(/^(\d{4})-(\d{2})-(\d{2})/);
    const now = new Date();

    bookingDatePickerState.baseId = baseId;
    bookingDatePickerState.mode = mode;
    bookingDatePickerState.triggerEl = triggerEl;
    if (m) {
        bookingDatePickerState.year = parseInt(m[1], 10);
        bookingDatePickerState.month = parseInt(m[2], 10) - 1;
        bookingDatePickerState.selectedYmd = `${m[1]}-${m[2]}-${m[3]}`;
    } else {
        bookingDatePickerState.year = now.getFullYear();
        bookingDatePickerState.month = now.getMonth();
        bookingDatePickerState.selectedYmd = null;
    }

    renderBookingDatePicker();
    pop.classList.remove('hidden');

    const anchor = triggerEl?.closest('.relative') || triggerEl;
    if (anchor) {
        const rect = anchor.getBoundingClientRect();
        const popWidth = 256;
        const popHeight = pop.offsetHeight || 275;
        let left = rect.left;
        if (left + popWidth > window.innerWidth - 12) {
            left = Math.max(12, window.innerWidth - popWidth - 12);
        }
        let top = rect.bottom + 6;
        if (top + popHeight > window.innerHeight - 12) {
            top = Math.max(12, rect.top - popHeight - 6);
        }
        pop.style.left = `${left}px`;
        pop.style.top = `${top}px`;
    }
}

function closeBookingDatePicker() {
    const pop = document.getElementById('booking_date_picker_popover');
    if (pop) pop.classList.add('hidden');
    bookingDatePickerState.baseId = null;
}

function shiftBookingDatePickerMonth(delta) {
    let y = bookingDatePickerState.year;
    let m = bookingDatePickerState.month + delta;
    if (m < 0) { m = 11; y -= 1; }
    if (m > 11) { m = 0; y += 1; }
    bookingDatePickerState.year = y;
    bookingDatePickerState.month = m;
    renderBookingDatePicker();
}

function selectBookingPickerDate(ymd) {
    const { baseId, mode } = bookingDatePickerState;
    if (!baseId) return;
    const parts = ymd.split('-');
    if (parts.length !== 3) return;

    const dateEl = document.getElementById(`${baseId}_date_display`);
    if (dateEl) {
        dateEl.value = `${parts[1]}/${parts[2]}/${parts[0]}`;
        syncHiddenFromDisplay(baseId, mode);
    }
    closeBookingDatePicker();
}

function renderBookingDatePicker() {
    const pop = document.getElementById('booking_date_picker_popover');
    if (!pop) return;

    const months = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
    const { year, month, selectedYmd } = bookingDatePickerState;
    const firstDay = new Date(year, month, 1).getDay();
    const daysInMonth = new Date(year, month + 1, 0).getDate();

    const now = new Date();
    const todayYmd = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;

    let cells = '';
    for (let i = 0; i < firstDay; i++) {
        cells += '<span></span>';
    }
    for (let d = 1; d <= daysInMonth; d++) {
        const ymd = `${year}-${String(month + 1).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
        const isSelected = ymd === selectedYmd;
        const isToday = ymd === todayYmd;
        let cls = 'h-7 w-7 mx-auto rounded-lg text-[11px] font-semibold flex items-center justify-center transition-colors cursor-pointer ';
        if (isSelected) {
            cls += 'bg-red-600 text-white shadow-xs';
        } else if (isToday) {
            cls += 'bg-red-50 text-red-600 border border-red-200 hover:bg-red-100';
        } else {
            cls += 'text-slate-700 hover:bg-slate-100';
        }
        cells += `<button type="button" onclick="selectBookingPickerDate('${ymd}')" class="${cls}">${d}</button>`;
    }

    pop.innerHTML = `
        <div class="flex items-center justify-between mb-2">
            <button type="button" onclick="shiftBookingDatePickerMonth(-1)" class="w-7 h-7 rounded-lg text-slate-500 hover:bg-slate-100 flex items-center justify-center cursor-pointer" title="Previous Month">&lsaquo;</button>
            <span class="text-xs font-bold text-slate-900">${months[month]} ${year}</span>
            <button type="button" onclick="shiftBookingDatePickerMonth(1)" class="w-7 h-7 rounded-lg text-slate-500 hover:bg-slate-100 flex items-center justify-center cursor-pointer" title="Next Month">&rsaquo;</button>
        </div>
        <div class="grid grid-cols-7 gap-0.5 text-center text-[10px] font-bold text-slate-400 mb-1">
            <span>Su</span><span>Mo</span><span>Tu</span><span>We</span><span>Th</span><span>Fr</span><span>Sa</span>
        </div>
        <div class="grid grid-cols-7 gap-0.5 text-center">
            ${cells}
        </div>
        <div class="mt-2 pt-2 border-t border-slate-100 flex items-center justify-between">
            <button type="button" onclick="selectBookingPickerDate('${todayYmd}')" class="text-[11px] font-semibold text-red-600 hover:text-red-700 cursor-pointer">Today</button>
            <button type="button" onclick="closeBookingDatePicker()" class="text-[11px] font-semibold text-slate-500 hover:text-slate-700 cursor-pointer">Close</button>
        </div>
    `;
}

document.addEventListener('click', function (e) {
    const pop = document.getElementById('booking_date_picker_popover');
    if (!pop || pop.classList.contains('hidden')) return;
    if (!e.target.isConnected) return;
    if (pop.contains(e.target)) return;
    if (bookingDatePickerState.triggerEl && bookingDatePickerState.triggerEl.contains(e.target)) return;
    closeBookingDatePicker();
});
