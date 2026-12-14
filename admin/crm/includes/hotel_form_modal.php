<?php
if (!isset($hotelDestinations) || !is_array($hotelDestinations)) {
    $hotelDestinations = [];
    if (isset($conn) && $conn instanceof mysqli) {
        $destResult = $conn->query("SELECT id, name, slug, country FROM destinations WHERE is_active = 1 ORDER BY display_order ASC, name ASC");
        if ($destResult) {
            while ($destRow = $destResult->fetch_assoc()) {
                $hotelDestinations[] = [
                    'id' => (int) $destRow['id'],
                    'name' => $destRow['name'],
                    'slug' => $destRow['slug'],
                    'country' => $destRow['country'] ?? '',
                ];
            }
        }
    }
}
?>
        <!-- Create / Edit Hotel modal -->
        <div class="modal fade" id="hotelFormModal" tabindex="-1" role="dialog" aria-labelledby="hotelFormModalLabel" aria-hidden="true" data-backdrop="static">
            <div class="modal-dialog modal-dialog-centered modal-xl hotel-form-dialog" role="document">
                <div class="modal-content hotel-form-shell">
                    <form id="hotelFormInner" action="#" method="post" novalidate onsubmit="return false;"
                        data-hotel-destinations="<?= htmlspecialchars(json_encode($hotelDestinations), ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="id" id="hotelFormId" value="">
                        <div class="modal-header hotel-form-hd text-white">
                            <h5 class="modal-title mb-0" id="hotelFormModalLabel"><i class="fas fa-hotel" aria-hidden="true"></i><span>Create Hotel</span></h5>
                            <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                        </div>
                        <div class="modal-body hotel-modal-bd">
                            <div class="row">
                                <div class="col-lg-8 mb-3 mb-lg-0">
                                    <div class="hotel-info-card">
                                        <div class="hotel-panel-hd-blue"><i class="fas fa-info-circle" aria-hidden="true"></i> Hotel Information</div>
                                        <div class="hotel-info-card-bd">
                                            <div class="row">
                                                <div class="col-md-7">
                                                    <div class="form-group">
                                                        <label class="label-req" for="hotelFormDestinationInput">Destination</label>
                                                        <div class="hotel-dest-combobox js-hotel-dest-combobox">
                                                            <input type="hidden" name="destination" id="hotelFormDestinationId" class="js-hotel-dest-id" value="">
                                                            <input type="text" class="form-control js-hotel-dest-input" id="hotelFormDestinationInput"
                                                                placeholder="Type to search destination" autocomplete="off">
                                                            <div class="hotel-dest-menu js-hotel-dest-menu" style="display:none;"></div>
                                                        </div>
                                                    </div>
                                                    <div class="form-group">
                                                        <label class="label-req" for="hotelFormCityInput">City</label>
                                                        <div class="hotel-city-combobox js-hotel-city-combobox">
                                                            <input type="hidden" name="city_id" id="hotelFormCityId" class="js-hotel-city-id" value="">
                                                            <input type="text" class="form-control js-hotel-city-input" id="hotelFormCityInput"
                                                                placeholder="Type to search city" autocomplete="off">
                                                            <div class="hotel-city-menu js-hotel-city-menu" style="display:none;"></div>
                                                        </div>
                                                    </div>
                                                    <div class="form-group">
                                                        <label class="label-req" for="hotelFormName">Hotel Name</label>
                                                        <input type="text" class="form-control" id="hotelFormName" name="hotel_name" placeholder="Enter hotel name" required>
                                                    </div>
                                                    <div class="form-group">
                                                        <div class="custom-control custom-checkbox">
                                                            <input type="checkbox" class="custom-control-input" id="hotelFormDefault" name="default_hotel">
                                                            <label class="custom-control-label font-weight-bold" for="hotelFormDefault">Set as default hotel for this city</label>
                                                        </div>
                                                        <div class="text-help">Only one hotel can be set as default per city</div>
                                                    </div>
                                                    <div class="form-group">
                                                        <label class="label-req" for="hotelFormStarCat">Star Category</label>
                                                        <select class="form-control" id="hotelFormStarCat" name="star_category" required>
                                                            <option selected>1 Star</option>
                                                            <option>2 Star</option>
                                                            <option>3 Star</option>
                                                            <option>4 Star</option>
                                                            <option>5 Star</option>
                                                        </select>
                                                        <div class="text-help">The official star category of the hotel</div>
                                                    </div>
                                                    <div class="form-group">
                                                        <label for="hotelFormStarRating">Star Rating</label>
                                                        <input type="number" class="form-control" id="hotelFormStarRating" name="star_rating" value="0" min="0" max="5" step="0.1">
                                                        <div class="text-help">The average customer rating out of 5</div>
                                                    </div>
                                                    <div class="form-group mb-md-0">
                                                        <label for="hotelFormReviewLink">Review Link</label>
                                                        <input type="url" class="form-control" id="hotelFormReviewLink" name="review_link" placeholder="https://...">
                                                    </div>
                                                </div>
                                                <div class="col-md-5">
                                                    <div class="form-group">
                                                        <label for="hotelFormImage">Hotel Image</label>
                                                        <div class="custom-file">
                                                            <input type="file" class="custom-file-input" id="hotelFormImage" name="image" accept=".jpg,.jpeg,.png,.gif">
                                                            <label class="custom-file-label" for="hotelFormImage">Choose file</label>
                                                        </div>
                                                        <div class="text-help">Recommended: 800×600 px. Max 2MB. JPG, PNG, GIF.</div>
                                                        <div class="text-disclaimer"><i class="fas fa-exclamation-triangle mr-1"></i>Use royalty-free or owned images only.</div>
                                                        <div class="text-tip"><i class="fas fa-check-circle mr-1"></i>Sources:
                                                            <a href="https://www.pexels.com" target="_blank" rel="noopener">Pexels</a> /
                                                            <a href="https://pixabay.com" target="_blank" rel="noopener">Pixabay</a> /
                                                            <a href="https://unsplash.com" target="_blank" rel="noopener">Unsplash</a>.
                                                        </div>
                                                        <div class="hotel-current-image-wrap" id="hotelFormCurrentImageWrap">
                                                            <div class="text-help mb-1">Current image</div>
                                                            <img src="" alt="Current hotel" id="hotelFormCurrentImage">
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="form-group mb-0">
                                                <label for="hotelFormAddress">Address</label>
                                                <textarea class="form-control" id="hotelFormAddress" name="address" rows="4" placeholder="Enter hotel address"></textarea>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-lg-4">
                                    <div class="hotel-sub-card">
                                        <div class="hotel-panel-hd-green">
                                            <span><i class="fas fa-bed" aria-hidden="true"></i> Room Types</span>
                                            <button type="button" class="btn btn-sm-h" id="btnAddRoomType">+ Add Room Type</button>
                                        </div>
                                        <div class="hotel-sub-card-bd">
                                            <div id="hotelRoomTypesEmpty" class="hotel-empty-box mb-0"><i class="far fa-image" aria-hidden="true"></i><span>No room types added yet. Click &quot;Add Room Type&quot; to add one.</span></div>
                                            <div id="hotelRoomTypesList" class="hotel-dynamic-list"></div>
                                        </div>
                                    </div>
                                    <div class="hotel-sub-card">
                                        <div class="hotel-panel-hd-teal">
                                            <span><i class="fas fa-utensils" aria-hidden="true"></i> Meal Plans</span>
                                            <button type="button" class="btn btn-sm-h" id="btnAddMealPlan">+ Add Meal Plan</button>
                                        </div>
                                        <div class="hotel-sub-card-bd">
                                            <div id="hotelMealPlansEmpty" class="hotel-empty-box mb-0"><i class="fas fa-utensils" aria-hidden="true"></i><span>No meal plans added yet. Click &quot;Add Meal Plan&quot; to add one.</span></div>
                                            <div id="hotelMealPlansList" class="hotel-dynamic-list"></div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer hotel-form-ft justify-content-start flex-wrap">
                            <button type="submit" class="btn btn-hotel-primary" id="hotelFormSubmitBtn"><i class="fas fa-save mr-2"></i><span id="hotelFormSubmitText">Create Hotel</span></button>
                            <button type="button" class="btn btn-hotel-delete-form" id="hotelFormDeleteBtn"><i class="fas fa-trash-alt mr-2"></i>Delete Hotel</button>
                            <button type="button" class="btn btn-hotel-ghost" data-dismiss="modal"><i class="fas fa-times mr-2"></i>Cancel</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="modal fade" id="hotelFormNoticeModal" tabindex="-1" role="dialog" aria-labelledby="hotelFormNoticeTitle" aria-hidden="true" data-backdrop="static">
            <div class="modal-dialog modal-dialog-centered hotel-form-notice-dialog" role="document">
                <div class="modal-content hotel-form-notice-card">
                    <div class="modal-body text-center">
                        <div class="hotel-form-notice-icon" id="hotelFormNoticeIcon" aria-hidden="true"><i class="fas fa-exclamation-triangle"></i></div>
                        <h5 class="hotel-form-notice-title" id="hotelFormNoticeTitle">Notice</h5>
                        <p class="hotel-form-notice-msg mb-0" id="hotelFormNoticeMessage"></p>
                    </div>
                    <div class="modal-footer justify-content-center">
                        <button type="button" class="btn hotel-form-notice-cancel" id="hotelFormNoticeCancel">Cancel</button>
                        <button type="button" class="btn hotel-form-notice-ok" id="hotelFormNoticeOk">OK</button>
                    </div>
                </div>
            </div>
        </div>
