# Promo code panel

A password-protected page for changing the promo code on several sites at once.
Needs PHP 7.4 or newer. No database.

| File | Purpose |
| --- | --- |
| `index.php` | The panel: sign in, edit the codes, save |
| `promo.php` | Script the sites load; puts the current code on the page |
| `common.php` | List of sites, and reading and saving the data |

## Install

1. Turn on PHP for the panel's domain.
2. Put the three `.php` files in the domain's root folder and delete the default `index.html`. The web server user (`www` in aaPanel) must be able to write to the folder.
3. Open the panel straight away and choose the password. Until this is done, anyone who opens the page can set it.
4. Enter the codes and press **Save**.
5. Add this line just above `</body>` on each site:

   ```html
   <script src="https://code.newuonogamevip.com/promo.php" async></script>
   ```

## Add a site

Add its domain, without `www`, to a group in `common.php`, then add the line above to the site.
The page must show the code in an element with one of these ids: `promo-code`, `promo-modal-code`, `promoCodeValue` or `dailyPromoCodeText`.

## Good to know

- The panel creates `data.php`, which holds the codes and the password hash. Never commit it.
- To reset a forgotten password, delete `data.php` and open the panel again. This also clears the saved codes.
- If the panel is unavailable, each site shows the code written in its own HTML.
