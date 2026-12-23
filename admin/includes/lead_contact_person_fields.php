<?php
/**
 * Person fields for Add/Edit Contact — reference layout with AI document upload.
 */
function lcRenderPersonFields($formId = 'profile')
{
    ?>
    <div class="lc-person-fields">
        <input type="file" id="lcAiFileInput" accept="image/jpeg,image/png,image/webp,image/gif,application/pdf,.jpg,.jpeg,.png,.webp,.gif,.pdf" hidden>

        <div class="lc-profile-photo-row">
            <div class="lc-profile-photo-preview" id="lcProfilePhotoPreview">
                <span class="lc-profile-photo-placeholder"><i class="fas fa-user"></i></span>
                <img src="" alt="Profile" class="lc-profile-photo-img d-none">
            </div>
            <div class="lc-profile-photo-meta">
                <label class="lc-profile-photo-label">Profile Image</label>
                <p class="lc-profile-photo-help">JPG, PNG, WEBP or GIF · Max 5 MB</p>
                <input type="hidden" name="clear_profile_photo" id="lcClearProfilePhoto" value="">
            </div>
            <div class="lc-profile-photo-actions">
                <label class="lc-profile-photo-btn mb-0">
                    <i class="fas fa-camera" aria-hidden="true"></i>
                    <span>Upload Photo</span>
                    <input type="file" name="profile_photo" id="lcProfilePhotoInput" accept="image/jpeg,image/png,image/webp,image/gif,.jpg,.jpeg,.png,.webp,.gif" hidden>
                </label>
                <button type="button" class="lc-profile-photo-clear d-none" id="lcProfilePhotoClear">Remove</button>
            </div>
        </div>

        <div class="lc-field-grid">
            <div class="lc-field">
                <label for="lcPersonTitle">Title</label>
                <div class="lc-input-wrap">
                    <select name="title" id="lcPersonTitle" class="form-control">
                        <option value="">Select title</option>
                        <option>Mr</option>
                        <option>Mrs</option>
                        <option>Ms</option>
                        <option>Master</option>
                        <option>Miss</option>
                    </select>
                </div>
            </div>
            <div class="lc-field">
                <label for="lcPersonName">Name <span class="lc-req">*</span></label>
                <div class="lc-input-wrap">
                    <input type="text" name="name" id="lcPersonName" class="form-control" required placeholder="Enter full name" autocomplete="name">
                </div>
            </div>

            <div class="lc-field">
                <label for="lcPersonEmailInput">Email <span class="lc-req">*</span></label>
                <div class="lc-input-wrap lc-input-icon">
                    <i class="fas fa-envelope" aria-hidden="true"></i>
                    <input type="email" id="lcPersonEmailInput" class="form-control" required placeholder="Enter email address" autocomplete="email">
                </div>
            </div>
            <div class="lc-field">
                <label>Mobile No.</label>
                <div class="lc-mobile-stack" id="lcContactRows"></div>
            </div>

            <div class="lc-field">
                <label for="lcPersonDobDisplay">Date of Birth</label>
                <div class="lc-input-wrap lc-input-icon">
                    <i class="fas fa-calendar-alt lc-dob-icon" aria-hidden="true" title="Choose date"></i>
                    <input type="text" id="lcPersonDobDisplay" class="form-control" placeholder="DD/MM/YYYY" inputmode="numeric" autocomplete="off" maxlength="10">
                    <input type="hidden" name="date_of_birth" id="lcPersonDob" value="">
                </div>
            </div>
            <div class="lc-field">
                <label for="lcPersonGender">Gender</label>
                <div class="lc-input-wrap">
                    <select name="gender" id="lcPersonGender" class="form-control">
                        <option value="">Select gender</option>
                        <option>Male</option>
                        <option>Female</option>
                        <option>Other</option>
                    </select>
                </div>
            </div>

            <div class="lc-field lc-city-wrap">
                <label for="lcPersonCity">City</label>
                <div class="lc-input-wrap lc-input-icon">
                    <i class="fas fa-search" aria-hidden="true"></i>
                    <input type="text" name="city" id="lcPersonCity" class="form-control" placeholder="Search city" autocomplete="off">
                </div>
                <div class="lc-city-dropdown" id="lcCitySearchDropdown"></div>
            </div>
            <div class="lc-field">
                <label for="lcPersonAddress">Physical Address</label>
                <div class="lc-input-wrap lc-input-icon">
                    <i class="fas fa-map-marker-alt" aria-hidden="true"></i>
                    <input type="text" name="address" id="lcPersonAddress" class="form-control" placeholder="Enter address" autocomplete="street-address">
                </div>
            </div>
        </div>

        <input type="hidden" name="email" id="lcPersonEmail" value="">
        <input type="hidden" name="mobile" id="lcPersonMobile" value="">
    </div>
    <?php
}
