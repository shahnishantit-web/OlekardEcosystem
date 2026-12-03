# Accessibility Report

**Status: Audit started; verification pending.**

## Implemented considerations

- Consumer theme supplies semantic text/surface/action colors.
- Existing buttons and fields retain Material interaction states and minimum control sizes.
- The main shell keeps Material 3 navigation semantics and selected state.
- Notification and profile icon actions have tooltips; home service shortcuts are text-labeled.
- Sign-out dialog has explicit Cancel and Sign out actions.
- Existing PIN widget retains its semantic wrapper on OTP entry.

## Verification still required

- Test TalkBack/VoiceOver labels and focus order across the main journey.
- Test 320–430 logical pixel widths and text scaling at 1.3–2.0.
- Verify keyboard avoidance for sign-in, registration, OTP and PIN reset.
- Check WCAG contrast for muted text, badges, service accents, disabled controls and navigation selection.
- Confirm QR screen remains scannable and accessible without exposing credential text to semantics unnecessarily.
- Check reduced-motion behavior across transitions.

No accessibility compliance claim is made until device-level checks are executed.
