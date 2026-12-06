import React, { useState } from "react";
import { connect } from "react-redux";
import { useNavigate } from "react-router";
import { validateOfferCode, clearOfferValidation, redeemPrivateOffer } from "../../store/action/subscriptionPortalAction";
import { formatPortalDate } from "../../shared/dateFormat";

/**
 * PrivateOfferSection — offer code input + validation + redemption.
 * Only usable by Account Owners (server enforces this; frontend hides for sub-users).
 */
const PrivateOfferSection = (props) => {
    const { offerValidation, loading, validateOfferCode, clearOfferValidation, redeemPrivateOffer } = props;
    const navigate = useNavigate();

    const [offerCode, setOfferCode] = useState("");
    const [redeemLoading, setRedeemLoading] = useState(false);
    const [redeemSuccess, setRedeemSuccess] = useState(false);
    const [redeemedAsFree, setRedeemedAsFree] = useState(false);

    const parsedFinalPrice = parseFloat(offerValidation?.pricing?.final_price);
    const isFreeOffer = Number.isFinite(parsedFinalPrice) && parsedFinalPrice === 0;

    const handleValidate = (e) => {
        e.preventDefault();
        if (!offerCode.trim()) return;
        validateOfferCode(offerCode.trim());
    };

    const handleClear = () => {
        setOfferCode("");
        clearOfferValidation();
        setRedeemSuccess(false);
        setRedeemedAsFree(false);
    };

    const handleRedeem = () => {
        if (!offerValidation) return;
        const paymentType = isFreeOffer ? 0 : 3; // 0 = TYPE_FREE, 3 = TYPE_MANUAL
        setRedeemLoading(true);
        redeemPrivateOffer(
            {
                offer_code: offerValidation.offer_code,
                payment_type: paymentType,
                notes: "",
            },
            (err) => {
                setRedeemLoading(false);
                if (!err) {
                    setRedeemedAsFree(isFreeOffer);
                    setRedeemSuccess(true);
                    clearOfferValidation();
                    setOfferCode("");
                }
            }
        );
    };

    return (
        <div className="sm-sub-card">
            <div className="sm-sub-card-header">
                <h4 className="fw-bold mb-0" style={{ color: "#092B48" }}>Private Offers</h4>
                <span className="text-muted small">Enter your exclusive offer code to unlock special pricing</span>
            </div>
            <div className="sm-sub-card-body">
                {redeemSuccess ? (
                    <div className="alert alert-success text-center py-4">
                        <i className="fa fa-check-circle fa-2x mb-2 d-block" />
                        {redeemedAsFree ? (
                            <>
                                <strong>Offer activated!</strong> Your free subscription is now active.
                            </>
                        ) : (
                            <>
                                <strong>Offer redeemed!</strong> Your subscription request is pending admin approval.
                            </>
                        )}
                        <div className="mt-3">
                            <button className="btn btn-primary btn-sm" onClick={() => navigate("/user/manage-subscription/portal")}>
                                View Subscriptions
                            </button>
                        </div>
                    </div>
                ) : (
                    <>
                        <form onSubmit={handleValidate} className="mb-4">
                            <div className="input-group">
                                <input
                                    type="text"
                                    className="form-control"
                                    placeholder="Enter offer code (e.g. SPECIAL2024)"
                                    value={offerCode}
                                    onChange={(e) => setOfferCode(e.target.value.toUpperCase())}
                                    maxLength={100}
                                    disabled={loading.offer}
                                />
                                <button
                                    type="submit"
                                    className="btn sm-btn-orange px-4"
                                    disabled={loading.offer || !offerCode.trim()}
                                >
                                    {loading.offer ? (
                                        <span className="spinner-border spinner-border-sm me-1" />
                                    ) : (
                                        <i className="fa fa-search me-1" />
                                    )}
                                    Validate
                                </button>
                                {offerValidation && (
                                    <button type="button" className="btn btn-light" onClick={handleClear}>
                                        <i className="fa fa-times" />
                                    </button>
                                )}
                            </div>
                        </form>

                        {offerValidation && (
                            <div className="border rounded p-4 bg-light-success">
                                <div className="d-flex align-items-center gap-2 mb-3">
                                    <i className="fa fa-tag text-success fs-5" />
                                    <strong className="text-success fs-6">Offer Validated!</strong>
                                    <span className="badge badge-success ms-auto">{offerValidation.offer_code}</span>
                                </div>

                                <div className="row g-3 fs-7 mb-3">
                                    <div className="col-6">
                                        <span className="text-muted">Plan</span>
                                        <div className="fw-bold">{offerValidation.plan?.name}</div>
                                    </div>
                                    <div className="col-6">
                                        <span className="text-muted">Tier</span>
                                        <div className="fw-bold text-uppercase">{offerValidation.plan?.tier || "—"}</div>
                                    </div>
                                    <div className="col-6">
                                        <span className="text-muted">Base Price</span>
                                        <div className="fw-bold">
                                            {offerValidation.plan?.currency_symbol}{offerValidation.pricing?.base_price}
                                        </div>
                                    </div>
                                    <div className="col-6">
                                        <span className="text-muted">Discount</span>
                                        <div className="fw-bold text-danger">
                                            -{offerValidation.plan?.currency_symbol}{offerValidation.pricing?.discount_amount}
                                        </div>
                                    </div>
                                    <div className="col-12">
                                        <span className="text-muted">Your Price</span>
                                        <div className="fw-bolder text-success fs-4">
                                            {offerValidation.plan?.currency_symbol}{offerValidation.pricing?.final_price}
                                        </div>
                                        <small className="text-muted">
                                            Applied rule: {offerValidation.pricing?.applied_rule?.replace(/_/g, " ")}
                                        </small>
                                    </div>
                                </div>

                                {offerValidation.expires_at && (
                                    <div className="alert alert-warning py-2 fs-8 mb-3">
                                        <i className="fa fa-clock-o me-1" />
                                        Offer expires: <strong>{formatPortalDate(offerValidation.expires_at)}</strong>
                                    </div>
                                )}

                                <button
                                    className="btn btn-success w-100"
                                    onClick={handleRedeem}
                                    disabled={redeemLoading}
                                >
                                    {redeemLoading ? (
                                        <span className="spinner-border spinner-border-sm me-2" />
                                    ) : (
                                        <i className="fa fa-check me-2" />
                                    )}
                                    {isFreeOffer ? "Activate Free Offer" : "Redeem Offer — Submit for Approval"}
                                </button>
                                <small className="text-muted d-block mt-2 text-center">
                                    {isFreeOffer
                                        ? "This offer has a zero payable amount and will be activated immediately."
                                        : "Your request will be reviewed by an administrator before activation."}
                                </small>
                            </div>
                        )}
                    </>
                )}
            </div>
        </div>
    );
};

const mapStateToProps = (state) => ({
    offerValidation: state.subscriptionPortal.offerValidation,
    loading: state.subscriptionPortal.loading,
});

const mapDispatchToProps = { validateOfferCode, clearOfferValidation, redeemPrivateOffer };

export default connect(mapStateToProps, mapDispatchToProps)(PrivateOfferSection);
