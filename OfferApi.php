<?php
if (session_status() != PHP_SESSION_ACTIVE) {
    session_cache_limiter('nocache');	
    session_start();
}

error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING & ~E_DEPRECATED);
date_default_timezone_set('America/New_York');

$serverName_ = $_SERVER['SERVER_NAME'] ?? ''; 
$repoName_= "";
  
// If running on localhost or 127.0.0.1 → development
if (in_array($serverName_, ['localhost', '127.0.0.1','bs-local.com'])) {      
    $repoName_="/".basename(dirname(__DIR__));
} 

define("BASEPATH_",$_SERVER['DOCUMENT_ROOT'].$repoName_);

include_once("KonnektiveApi.php");
require_once (BASEPATH_.'/vendor/autoload.php'); // Stripe SDK
use Stichoza\GoogleTranslate\GoogleTranslate;
use DeepL\Translator; 

class OfferApi extends KonnektiveApi {
	
    public $campaignId;
    public $paypalSandboxId;
    public $paypalProductionId;
    public $stripeSandboxId;
    public $stripeProductionId;
    public $corporateName;
    public $customDescriptor="";
    public $returnAddress;
    public $everflowOfferId;
    public $companyAddress;
    public $companyEmailAddress;
    public $companyEmailAddress1;
    public $companyPhoneNumber;
    public $upsells;
    public $countries;
    public $currency;
    public $currencySymbol;
    public $coupons;
    public $shipProfiles;
    public $checkoutType;
    public $offerProducts;
    public $upsaleProducts;
    public $taxes;
    public $zones;
    public $storePickup;
    public $currentPageType;  
    public $stripePaymentWallet;
    public $stripeKeys=[];  
    public $geoLangSelected=false;
    public $browserLangDefault;
    public $targetLanguage = "en";
    public $default_country="US";
    private $deepLKey; //api key
    private $cacheBustKey = "7f3a1c9e-58b2-4d6a-9c11-e2b4f0a6d7c3"; //secret for ?bustCampaignCache=
    public $sessionCountry;
    public $twCodFunnel = false; //Taiwan COD funnel (custom_config tw_cod, or a Taiwan visitor), set in integrated/setup.php
    public $countryName="United States";
    public $reOrderDays;
    
	
    public function __construct() {
         parent::__construct();
         $this->deepLKey = getenv('DEEPL_KEY');
    }

    public function setupOffer($config, $queryCampaign=true, $clickEventFire=false,$setInvalidView=true){
        
        foreach ($config as $key => $value) {
            switch($key){
                case 'campaignId':
                    $this->campaignId= $value;                    
                    break;
                case 'targetLanguage':
                    $this->targetLanguage= $value;                    
                    break;                
                case 'paypalSandboxId':
                    $this->paypalSandboxId= $value;    
                    break;
                case 'paypalProductionId':
                    $this->paypalProductionId= $value;    
                    break;
                case 'stripeSandboxId':
                    $this->stripeSandboxId= $value;    
                    break;
                case 'stripeProductionId':
                    $this->stripeProductionId= $value;    
                    break;
                case 'corporateName':
                    $this->corporateName= $value;    
                    break;
                case 'customDescriptor':
                    $this->customDescriptor= $value;    
                    break;
                case 'companyAddress':
                    $this->companyAddress= $value;    
                    break;
                case 'companyEmailAddress':
                    $this->companyEmailAddress= $value;    
                    break;
                case 'companyEmailAddress1':
                    $this->companyEmailAddress1= $value;    
                    break;
                case 'companyPhoneNumber':
                    $this->companyPhoneNumber= $value;    
                    break;
                case 'returnAddress':
                    $this->returnAddress= $value;    
                    break;
                case 'everflowOfferId':
                    $this->everflowOfferId= $value;    
                    break;
                case 'campaignFunnel':
                    $this->upsells= $value;    
                    break;
                case 'checkoutType':
                    $this->checkoutType= $value;    
                    break;
                case 'stripeKeys':
                    $this->stripeKeys= $value;    
                    break;
                case 'stripePaymentWallet':
                    $this->stripePaymentWallet= $value;    
                    break;               
            }
        }

        if($queryCampaign){
            if(isset($_GET['bustCampaignCache']) && hash_equals($this->cacheBustKey, (string)$_GET['bustCampaignCache'])){
                $this->clearCampaignCache($this->campaignId); //force a fresh fetch below
            }

            //get the campaign setup
            $resp=json_decode($this->get_campaign($this->campaignId));
        
            if($resp->result==="SUCCESS"){   
                
                //sort countries
                usort($resp->countries, function ($a, $b) {
                    return strcmp($a->countryName, $b->countryName);
                });

                $this->countries=$resp->countries;

                $this->offerProducts=array_filter($resp->products, function($item) {
                    return $item->productType === 'OFFER';
                });

                $this->upsaleProducts=array_filter($resp->products, function($item) {
                    return $item->productType === 'UPSALE';
                });

                $this->currency=$resp->currency;
                $this->currencySymbol=$resp->currencySymbol;
                $this->coupons=$resp->coupons;
                $this->shipProfiles=$resp->shipProfiles;
                $this->taxes=$resp->taxes;
                $this->zones=$resp->zones;
                $this->storePickup=$resp->storePickup;
                $this->reOrderDays=$resp->reOrderDays;
                
        
            }else{
                echo '<div style="font-family:sans-serif;color:red; padding:10px;border:1px solid red;">'.$resp->message.'</div>';
                exit;
            }
            if(!isset($_GET['paypalAccept'])){
                $this->landers_clicks_import(setInvalidView:$setInvalidView); //initiate click import call
            }
        }else if($clickEventFire){
            if(!isset($_GET['paypalAccept'])){
                $this->landers_clicks_import(setInvalidView:$setInvalidView); //initiate click import call
            }
        }
    }

    //get coupons
    //get coupons
    public function getCoupon($couponCode){
        if(!is_array($couponCode)){
          
            $data=array_values(array_filter($this->coupons, function($item) {
					return stripos($item->couponCode, $couponCode) !== false;
			  }))[0];

            if(isset($data)){
                $discountAmount='<input type="hidden" id="couponDiscountPrice1"  name="couponDiscountPrice1" value="'.$data->discountPrice.'"/>';
                if($data->discountType=="PERCENT"){
                    $discountAmount='<input type="hidden" id="couponDiscountPerc1"  name="couponDiscountPerc1" value="'.$data->discountPerc.'"/>';
                }

                return '<div style="display:none;">'. 
                            '<input type="hidden" id="couponCode1" name="couponCode1" value="'.$data->couponCode.'"/>'. 
                            '<input type="hidden" id="couponDiscountType1"  name="couponDiscountType1" value="'.$data->discountType.'"/>'
                            .$discountAmount.
                            '<input type="hidden" id="couponCampaignProductId1"  name="couponCampaignProductId1" value="'.$data->campaignProductId.'"/>'.
                    '</div>';
            }
        }else if(is_array($couponCode)){
          
                $filteredCoupon = array_filter($this->coupons, function($item) use ($couponCode) {
                                return in_array($item->couponCode, $couponCode);
                      });
                  
                $couponInputs='<div style="display:none;">';                    
                foreach ($filteredCoupon as $key => $value) {   
                        $couponInputs.='<input type="hidden" id="'.$filteredCoupon[$key]->couponCode.'_"';
                        $couponInputs.=' value="'.$filteredCoupon[$key]->couponCode.'" ';
                        $couponInputs.=' couponDiscountType="'.$filteredCoupon[$key]->couponCode.'" ';
                        $couponInputs.=' couponCampaignProductId="'.$filteredCoupon[$key]->campaignProductId.'" ';

                        if($filteredCoupon[$key]->discountType=="PERCENT"){
                            $couponInputs.=' couponDiscountPerc="'.$filteredCoupon[$key]->discountPerc.'" ';
                        }else{
                            $couponInputs.=' couponDiscountPrice="'.$filteredCoupon[$key]->discountPrice.'" ';
                        }       
                        $couponInputs.=' />';                    
                }
                
                $couponInputs.='</div>';

              return $couponInputs;
        }
        
    }

    public function haveAlternativePayment($country){
        switch($country){
            case "Austria":
            case "Poland":
            case "Belgium":
            case "Finland":
                return true;
            default:
                return false;
        }
    }

    public function stichoza_google_translate($text){

        $tr = new GoogleTranslate($this->targetLanguage); 
        return $tr->translate($text);
    }

    public function searchZipCode($query='', $country_code='', $extraParams=[]){
        //the TW address data only uses the formal 臺 (e.g. 臺北市), but shoppers almost always type 台 (台北, 台中, 台南, 台東) - which returned no suggestions and got wiped on blur
        // if (strtolower($country_code) == 'tw') {
        //     $query = str_replace('台', '臺', $query);
        // }

        //$upstreamUrl = 'http://localhost/api-melara/address-api/suggest.php?q=' . urlencode($query) . '&country=' . urlencode($country_code). '&lang=' . urlencode($this->targetLanguage);

        $upstreamUrl = 'https://api.melarapro.com/address-api/suggest.php?q=' . urlencode($query) . '&country=' . urlencode($country_code). '&lang=' . urlencode($this->targetLanguage);
        foreach ($extraParams as $key => $value) {
            if ($value === '' || $value === null) continue;
            $upstreamUrl .= '&' . urlencode($key) . '=' . urlencode($value);
        }

            $ch = curl_init($upstreamUrl);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER     => ['X-API-Key: WEB-PROXY-KEY-67890'],
                CURLOPT_TIMEOUT        => 15,
                CURLOPT_PROXY          => ""
            ]);

            $body = curl_exec($ch);
            $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlError = curl_error($ch);
            curl_close($ch);

            if ($body === false) {
                http_response_code(502);
                echo json_encode(['success' => false, 'error' => 'Upstream request failed: ' . $curlError]);
                exit;
            }

            http_response_code($status ?: 502);
            echo $body;
    }

  
    public function deepLTranslate($text) {
        if($this->targetLanguage=="en"){
            return $text;
        }else{
            // Map language codes to DeepL supported codes
            $deepLLanguageMap = [
                'pt-br' => 'pt-BR',    // Portuguese (Brazil)
                'pt-pt' => 'pt-PT',    // Portuguese (Portugal)
                'mx' => 'es',
                'sr-latn' => 'sr'
            ];

            // Get the correct DeepL language code
            $deeplLang = $deepLLanguageMap[$this->targetLanguage] ?? $this->targetLanguage;

            $translator = new Translator($this->deepLKey);
            $result = $translator->translateText(
                $text,
                null,
                $deeplLang,
                ['tagHandling' => 'html']
            );
            return $result->text;
        }
    }

    public function initProductAddOn($productName=""){
       return $this->initProduct($productName,null);
    }

    public function invalidView($setInvalidView=true){
        if(isset($_GET['gtmetrix']) || !$setInvalidView){
            return;
        }
        if(strpos($this->currentPageType,"upsellPage")!==false || strpos($this->currentPageType,"thankyouPage")!==false){
                // if(isset($_SESSION['sessionCountry'])){
                //     if($_SESSION['sessionCountry']!=$this->sessionCountry){
                //          header("Location: ".$this->requestURI());
                //     }
                // }
                // if(isset($_SESSION['order_data_'.$this->campaignId])){//redirect if order_data not exist or orderId is not exists
                //     if($_SESSION['order_data_'.$this->campaignId]["orderId"]!==$_GET['orderId']){
                //         header("Location: ".$this->requestURI());
                //     }
                // }else{
                //      header("Location: ".$this->requestURI());
                // } 
                if(!isset($_SESSION['order_data_'.$this->campaignId])){//redirect if order_data not exist or orderId is not exists
                     header("Location: ".$this->requestURI());
                     exit;
                }
        }
    }

    public function initProduct($productName="",$orderData=""){
 
            if (is_array($orderData)) {

                //execute basic 3ds
                if ($orderData['finalizeTransaction'] == 1) {
                            $data = json_decode($orderData['orderData']); 
                            
                            if(isset($_GET['upsell'])){  
                                $_SESSION['order_data_'.$this->campaignId]['items']= $data->items ;
                            } else {
                                $filteredMainProduct = array_values(array_filter($data->items, function($item) {
                                    return $item->productId===$_SESSION['mainProductId_'.$this->campaignId];
                                })); 

                                $mainQty = (($this->upsells[0]['baseQtyFromCheckout']===true) ? $_SESSION['order_data_'.$this->campaignId]['mainProductQty'] : 1);
                                
                                unset($_SESSION['order_data_'.$this->campaignId]); //clear order data first
                                $_SESSION['order_data_'.$this->campaignId] =[
                                    "campaignId" => $data->campaignId,
                                    "emailAddress" => $data->emailAddress,
                                    "firstName" => $data->firstName,
                                    "lastName" => $data->lastName,                                
                                    "mainProductQty" => $mainQty,
                                    "mainProductId" => $filteredMainProduct[0]->productId,
                                    "mainProductPrice" => $filteredMainProduct[0]->price,
                                    "orderId" => $data->orderId,
                                    "paySource" => $data->paySource, 
                                    "prepaidType" =>$data->prepaidType,                         
                                    "items"=> $data->items                 
                                ];
                            }            

                            unset($_SESSION['token']); //clear token in every successful purchase 
                            if($this->funnelPage()!=="payment" && $this->funnelPage()!=="checkout" && $this->funnelPage()!=="index" && !str_contains($this->funnelPage(), "checkout")){

                                $filtered = array_values(array_filter($data->items, function($item){
                                    return $item->productId===$_SESSION["stored_products_order_".$this->campaignId]["product1_id"];
                                }));

                                // If the accepted product is the no-thanks popup downsell, fire the
                                // downsell-specific Everflow event instead of the main upsell one.
                                $efEventId = $this->resolveDownsellEverflowEventId($this->funnelPage())
                                             ?? $this->nextFunnelPage()['everflowEventId'];

                                header("Location: ".$this->requestURI().$this->nextFunnelPage()['yesBtnTo'].".php?orderId=".$data->orderId.
                                                  "&amount=".round((float)$filtered[0]->price,2).
                                                  "&oid=".$this->everflowOfferId.
                                                  "&event_id=".$efEventId.
                                                  "&upsell=true");
                                exit;
                            } else {
                                header("Location: ".$this->requestURI().$this->upsells[0]['page'].".php?orderId=".$data->orderId.
                                                  "&amount=".round($data->totalAmount,2).
                                                  "&oid=".$this->everflowOfferId.
                                                  "&main=true");
                                exit;
                            }
                }
            }else if($orderData!==null){
                echo '<div style="font-family:sans-serif;color:red; padding:10px;border:1px solid red;"><b>initProduct()</b> method requires <b>orderData</b>. example: initProduct(productName:"xxx",<b>orderData:$_POST<b/>); </div>';
                exit;
            }


            if(!isset($_SESSION['token'])){
                    $_SESSION['token'] = bin2hex(random_bytes(32));//create token here
            }          
          
            $element="";
            if(strpos($this->currentPageType,"upsellPage")!==false){
          
                //product upsale
                if(count($this->nextFunnelPage()['productIds'])==1){                      
                      
                      $filtered = array_values(array_filter($this->upsaleProducts, function($item) {
                                return stripos($item->campaignProductId, $this->nextFunnelPage()['productIds'][0]) !== false;
                      }));  
                      
                      $defaultPrice = $filtered[0]->price;
                      //   $defaultQty = (($this->nextFunnelPage()['baseQtyFromCheckout']===true) ? $_SESSION['order_data_'.$this->campaignId]['mainProductQty'] : 1);
                      
                      // accumulateQty: checkout qty + all accepted upsell qtys (e.g. 3 + 10 = 13)
                      // baseQtyFromCheckout: checkout qty only (e.g. 3)
                      // default: always 1
                      if (($this->nextFunnelPage()['accumulateQty'] ?? false) === true) {
                            $defaultQty = $_SESSION['order_data_'.$this->campaignId]['accumulatedQty']
                                        ?? $_SESSION['order_data_'.$this->campaignId]['mainProductQty'];
                        } else if ($this->nextFunnelPage()['baseQtyFromCheckout'] === true) {
                            $defaultQty = $_SESSION['order_data_'.$this->campaignId]['mainProductQty'];
                        } else {
                            $defaultQty = 1;
                        }
                        
                      $defaultActualPrice = round(((double) $filtered[0]->price * $defaultQty),2);
                      $maxOrderQty=$filtered[0]->maxOrderQty;
                     
                      //product variants
                      $firstVariantId="";
                      if(count($filtered[0]->variants)!=0){
                          $element.="<select id='product_variants' name='product_variants'>";
                                foreach ($filtered[0]->variants as $key => $value) {
                                    if($firstVariantId==""){
                                        $firstVariantId=$filtered[0]->variants[$key]->variantDetailId;
                                    }
                                    $element.="<option value='".$filtered[0]->variants[$key]->variantDetailId.
                                              "' title='".$filtered[0]->variants[$key]->title.
                                              "' variantOptionSequence1='".$filtered[0]->variants[$key]->variantOptionSequence1.
                                              "' variantName1='".$filtered[0]->variants[$key]->variantName1."'></option>";	
                                }
                          $element.="</select>";
                      }

                      $element.="<input type='hidden' class='_product_order' id='prod_id' value='".$filtered[0]->campaignProductId.
                                            "' prodname='".$filtered[0]->productName.
                                            "' maxqty='".$filtered[0]->maxOrderQty.
                                            "' unitprice='".$filtered[0]->price.
                                            "' shipping='".$filtered[0]->shippingPrice.
                                            "' quantity='".$defaultQty."'".
                                            (($firstVariantId!="") ? " variantId='".$firstVariantId."'": "")."/>";

                    
                     
    
                }else if(count($this->nextFunnelPage()['productIds']) > 0){
                      $filterIds=$this->nextFunnelPage()['productIds'];

                      // array_values() so $selectedProd->product is 0-indexed; pages read product[0]
                      $filtered = array_values(array_filter($this->upsaleProducts, function($item) use ($filterIds) {
                                return in_array($item->campaignProductId, $filterIds);
                      }));

                      $defaultProd = array_values(array_filter($this->upsaleProducts, function($item) use ($filterIds) {
                            if($this->nextFunnelPage()['baseQtyFromCheckout']===true){
                                return in_array($item->campaignProductId, $filterIds) && $item->maxOrderQty==$_SESSION['order_data_'.$this->campaignId]['mainProductQty'];
                            }else{
                                return in_array($item->campaignProductId, $filterIds);
                            }

                      }));

                      // preserve the priority order defined in productIds (first id = default) instead of
                      // whatever order the CRM API happened to return the products in
                      usort($defaultProd, function($a, $b) use ($filterIds) {
                            return array_search($a->campaignProductId, $filterIds) <=> array_search($b->campaignProductId, $filterIds);
                      });

                      //product variants
                      $firstVariantId="";
                      if(count($defaultProd[0]->variants)!=0){
                          $element.="<select id='product_variants' name='product_variants'>";
                                foreach ($defaultProd[0]->variants as $key => $value) {
                                    if($firstVariantId==""){
                                        $firstVariantId=$defaultProd[0]->variants[$key]->variantDetailId;
                                    }

                                    $element.="<option value='".$defaultProd[0]->variants[$key]->variantDetailId.
                                              "' title='".$defaultProd[0]->variants[$key]->title.
                                              "' variantOptionSequence1='".$defaultProd[0]->variants[$key]->variantOptionSequence1.
                                              "' variantName1='".$defaultProd[0]->variants[$key]->variantName1."'></option>";	
                                }
                          $element.="</select>";
                      }

                      $defaultPrice=$defaultProd[0]->price;
                      $defaultQty=$defaultProd[0]->maxOrderQty;
                      $defaultActualPrice = round(((double) $defaultProd[0]->price * $defaultQty),2);
                      $maxOrderQty=$defaultProd[0]->maxOrderQty;
                      $element.="<input type='hidden' class='_product_order' id='prod_id' value='".$defaultProd[0]->campaignProductId.
                                                "' prodname='".$defaultProd[0]->productName.
                                                "' maxqty='".$defaultProd[0]->maxOrderQty.
                                                "' unitprice='".$defaultProd[0]->price.
                                                "' shipping='".$defaultProd[0]->shippingPrice.
                                                "' quantity='".$defaultQty."'".
                                                (($firstVariantId!="") ? " variantId='".$firstVariantId."'": "")."/>";
                     
                      $element.="<select id='upsellProds' name='upsellProds'>";
                        foreach ($filtered as $key => $value) {
                            $element.="<option value='".$filtered[$key]->campaignProductId."' prodId='".$filtered[$key]->campaignProductId."' quantity='".$filtered[$key]->maxOrderQty."' price='".$filtered[$key]->price."'></option>";	
						}
                      $element.="</select>";

                      
                }

                if($productName!=""){
                     $filtered = array_values(array_filter($this->upsaleProducts, function($item) use ($productName) {
                            return stripos($item->productName, $productName) !== false;
                     }));
                }
   
                //everflow event id
                $element.='<input type="hidden" id="everFlowEventId" name="everFlowEventId" value="'.$this->nextFunnelPage()['everflowEventId'].'"/>';
                //everflow event id used only when the no-thanks popup downsell is accepted (set per funnel page, currently US config only)
                $element.='<input type="hidden" id="downsellEverFlowEventId" name="downsellEverFlowEventId" value="'.($this->nextFunnelPage()['downsellEverflowEventId'] ?? '').'"/>';
                //first upsell page: integrated.js refires the base Everflow conversion here if it did not fire on checkout
                $element.='<input type="hidden" id="efFirstUpsell" name="efFirstUpsell" value="'.(($this->upsells[0]['page'] ?? '')===$this->funnelPage() ? '1' : '0').'"/>';
                if($_SESSION['order_data_'.$this->campaignId]["prepaidType"]!==null){
                    $element.='<input type="hidden" id="paySource" name="paySource" paysource="'.$_SESSION['order_data_'.$this->campaignId]["prepaidType"].'"/>';
                }else{
                    $element.='<input type="hidden" id="paySource" name="paySource" paysource="'.$_SESSION['order_data_'.$this->campaignId]["paySource"].'"/>';
                }

            }else{
                //product offer                  
                if($productName==""){
                    $filtered =$this->offerProducts;
                }else{                
                    $filtered = array_values(array_filter($this->offerProducts, function($item) use ($productName) {
                        return stripos($item->productName, $productName) !== false;
                    }));
                }
            }            

            if(strpos($this->currentPageType,"thankyouPage")!==false){
                $element.='<input type="hidden" id="sessionId" name="sessionId" value="'.$_SESSION['session_id_'.$this->campaignId].'"/>';
                return (object) array('hiddenInputs'=> '<div style="display:none;">'.$element.' </div>'); //return the first product filtered
            }else{
                $element.='<input type="hidden" id="token" name="token" token="'. $_SESSION['token'].'"/>'; // add token             
                $element.='<input type="hidden" id="prodCurrency" name="prodCurrency" currencySymbol="'.$this->currencySymbol.'" value="'.$this->currency.'"/>';
                $element.='<input type="hidden" id="merchantName" name="merchantName"  value="'.$this->corporateName.'"/>';
                //fallback Everflow offer id for EF.click on direct links without oid in the url
                $element.='<input type="hidden" id="everFlowOfferId" name="everFlowOfferId" value="'.$this->everflowOfferId.'"/>';
                

                 if(count($this->stripeKeys) > 0){
                    $listCountries=array();
                    foreach ($this->countries as $country) {
                        if (isset($country->countryCode)) {
                            $listCountries[] = $country->countryCode;
                        }
                    }

                    if($this->stripePaymentWallet!=""){
                        $element.='<input type="hidden" id="stripePaymentWallet" name="stripePaymentWallet"  value="'.$this->stripePaymentWallet.'"/>';
                    }
                    
                    $element.="<input type='hidden' id='stripeCountries' name='stripeCountries'  value='".implode(",", $listCountries)."'/>";
                    $element.='<input type="hidden" id="stripePublishableKey_sandbox" name="stripePublishableKey_sandbox"  value="'.$this->stripeKeys["sandbox_publicKey"].'"/>';
                    $element.='<input type="hidden" id="stripePublishableKey_live" name="stripePublishableKey_live"  value="'.$this->stripeKeys["live_publicKey"].'"/>';
                }else{
                    $element.="<input type='hidden' id='stripeCountries' name='stripeCountries'  value='".implode(",", $listCountries)."'/>";
                }    
                    $element.="<input type='hidden' id='userCountry' name='userCountry'  value='".strtoupper($_SESSION['sessionCountry'])."'/>";
                    $element.="<input type='hidden' id='userLang' name='userLang'  value='".$_SESSION['lang']."'/>";
                    if(str_contains($this->funnelPage(), "checkout") || str_contains($this->funnelPage(), "payment")){
                         $element.="<input type='hidden' id='checkoutPaymentType' name='checkoutPaymentType' value='credit-card'/>";
                    }                  
                
                    return (object) array('hiddenInputs'=> '<div style="display:none;">'.$element.' </div>',
                                  'product' => $filtered,
                                  'price' => $defaultPrice,
                                  'qty' => $defaultQty,
                                  'maxOrderQty' => $maxOrderQty,
                                  'pricexqty' => $defaultActualPrice); //return the first product filtered

            }                
    }

    public function formatNumber($amount, $forceDecimals=false){
          $forceToZeroDecimal=number_format($amount, 2);
          $decimal= (is_numeric($amount) && floor($amount) != $amount) ? 2 : 0 ;

          if($this->currencySymbol=="NT$" || $this->currencySymbol=="¥" || $this->currencySymbol=="₩" ){
                $forceToZeroDecimal=number_format($amount, 0);
          }
          
          if($this->countryName=="Indonesia"){
                return $this->currencySymbol.number_format($amount, 0, ',', '.');
          }

          if($this->currencySymbol=="R$"){
                return $this->currencySymbol." ".number_format($amount, $decimal, ',', '.');
          }

          if($this->countryName=="Netherlands" && $this->currencySymbol=="€"){
            return $this->currencySymbol.' '.number_format($amount, $decimal, ',', '.');
          } else if($this->currencySymbol=="€"){                    
            return number_format($amount, $decimal, ',', '.') . ' '.$this->currencySymbol;
          }

          if($this->currencySymbol=="₫"){
            return number_format(round($amount), 0, ',', '.') . ' '.$this->currencySymbol;
          }

          if($this->currencySymbol=="MX$"){
            return "$".(($amount == floor($amount)) ? number_format($amount, 0) : $forceToZeroDecimal). ' MXN';
          }

          if($this->currencySymbol=="RON"){
            return number_format($amount, $decimal, ',', '.'). ' lei';
          }

          if($this->countryName=="Denmark"){
            return number_format($amount, $decimal, ',', '.'). ' kr.';
          }else if($this->currencySymbol=="kr"){
            return number_format($amount, $decimal, ',', ' '). ' kr';
          }


          if($this->currencySymbol=="PKRs"){
            return "PKR".' '.number_format($amount, 0);
          }

          if($this->currencySymbol=="Ft" || $this->currencySymbol=="zł" || $this->currencySymbol=="Kč" || $this->currencySymbol=="Kr"){
            if($this->currencySymbol=="Kr"){
                return number_format($amount,$decimal, ',', ' ') . ' '.strtolower($this->currencySymbol).".";
            }else{
                return number_format($amount,$decimal, ',', ' ') . ' '.$this->currencySymbol;
            }

          }

          if($this->currencySymbol=="CHF" || $this->currencySymbol=="Fr." || $this->currencySymbol=="Fr" || strtoupper($this->currency)=="CHF"){
            return "CHF ".number_format($amount, ($forceDecimals ? 2 : $decimal), '.', "'");
          }

          if($this->currencySymbol=="RSD" || $this->currencySymbol=="din." || $this->currencySymbol=="din" || strtoupper($this->currency)=="RSD"){
            return number_format($amount, ($forceDecimals ? 2 : $decimal), ',', '.') . ' RSD';
          }

          if($this->currencySymbol=="QR"){
            return $this->currencySymbol." ".(($amount == floor($amount)) ? number_format($amount, 0) : $forceToZeroDecimal);    
          }

          if($this->currencySymbol=="TL"){
            return number_format($amount, $decimal, ',', '.')." ".$this->currencySymbol;
          }

          return $this->currencySymbol."".(($amount == floor($amount)) ? number_format($amount, 0) : $forceToZeroDecimal);      
    }

    public function detectBrowserLanguage($available,$default='en')
    {  
        if (empty($_SERVER['HTTP_ACCEPT_LANGUAGE'])) {
            // Bots/crawlers (facebookexternalhit, curl, ...) send no Accept-Language.
            // Still record the default, otherwise definedLanguages() looks up a null
            // key and language-selector.php fatals with a TypeError (HTTP 500).
            $this->browserLangDefault = (!isset($_SESSION['lang'])) ? $default : $_SESSION['lang'];
            return $this->browserLangDefault;
        }

        $availableKeys = array_keys($available);

        $langs = explode(',', $_SERVER['HTTP_ACCEPT_LANGUAGE']);
        $parsed = [];

        // Step 1: Parse header
        foreach ($langs as $lang) {
            if (strpos($lang, ';q=') !== false) {
                list($code, $q) = explode(';q=', $lang);
            } else {
                $code = $lang;
                $q = 1.0;
            }

            $code = strtolower(trim($code));
            $parsed[$code] = (float)$q;
        }

        arsort($parsed);
        $newArray = array_slice($parsed, 0, 1, true);
      
        // Step 2: Matching logic
        foreach ($newArray as $browserLang => $q) {

            // Exact match (pt-br === pt-br)
            if (isset($available[$browserLang])) {
                $this->browserLangDefault=(!isset($_SESSION['lang'])) ? $browserLang : $_SESSION['lang'];
                return $this->browserLangDefault;
            }

            // Extract base (pt-br → pt)
            $base = explode('-', $browserLang)[0];

            // Special-case Chinese: script/region determines Hant vs Hans
            if ($base === 'zh') {
                $traditionalRegions = ['zh-tw', 'zh-hk', 'zh-mo', 'zh-hant'];
                $simplifiedRegions  = ['zh-cn', 'zh-sg', 'zh-hans'];

                if (in_array($browserLang, $traditionalRegions, true) && isset($available['zh-hant'])) {
                    $this->browserLangDefault = (!isset($_SESSION['lang'])) ? 'zh-hant' : $_SESSION['lang'];
                    return $this->browserLangDefault;
                }

                if (in_array($browserLang, $simplifiedRegions, true) && isset($available['zh-hans'])) {
                    $this->browserLangDefault = (!isset($_SESSION['lang'])) ? 'zh-hans' : $_SESSION['lang'];
                    return $this->browserLangDefault;
                }

                // Bare "zh" with no region — pick a sensible default (simplified is the common web default)
                if (isset($available['zh-hans'])) {
                    $this->browserLangDefault = (!isset($_SESSION['lang'])) ? 'zh-hans' : $_SESSION['lang'];
                    return $this->browserLangDefault;
                }
            }

            //Base match (en-US → en)
            if (isset($available[$base])) {
                $this->browserLangDefault = (!isset($_SESSION['lang'])) ? $base : $_SESSION['lang'];
                return $this->browserLangDefault;
            }

            //Prefix match (zh → zh-hant)
            foreach ($availableKeys as $key) {
                if (str_starts_with($key, $base)) {
                    $this->browserLangDefault = (!isset($_SESSION['lang'])) ? $key : $_SESSION['lang'];
                    return $this->browserLangDefault;
                }
            }
        }

        // fallback
        //return $default;
        return null;
    }

    // Cache-bust value for static files (?t=): the file's last modified time,
    // so the browser only downloads a file again after it actually changed.
    // $path is relative to the project root, e.g. "public/js/checkout.js"
    public function assetVersion($path){
        $file = BASEPATH . '/' . preg_replace('#^(\./|/)+#', '', $path);
        return is_file($file) ? filemtime($file) : 1;
    }

    public function languages($subFolder=""){
        $directory = BASEPATH.$subFolder."/lang"; // Replace with your directory path
        $folders = array();

        if (is_dir($directory)) {
            // Get all files and directories in the specified path
            $items = scandir($directory);
            $activeLang = "English";

            foreach ($items as $item) {
                // Skip the special "." (current directory) and ".." (parent directory) entries
                if ($item !== '.' && $item !== '..') {
                    $path = $directory . DIRECTORY_SEPARATOR . $item;
                    // Check if the item is a directory
                    if (is_dir($path) && $item !="system") {
                        switch ($item){
                            case 'de':
                                $folders['de'] = 'Deutsch'; 
                                break;

                            case 'pl':
                                $folders['pl'] = 'Polski'; 
                                break;
                                
                            case 'ja':
                                $folders['ja'] = '日本語';
                                break;

                            case 'pt-br':
                                $folders['pt-br'] = 'Português (Brasil)'; 
                                break;

                            case 'zh-hant':
                                $folders['zh-hant'] = '繁體中文';
                                break;  
                                
                            case 'zh-hans':
                                $folders['zh-hans'] = '简体中文';
                                break;  
                            
                            case 'fr':
                                $folders['fr'] = 'Français';
                                break;

                            case 'es':
                                $folders['es'] ='Español';
                                break;
                            
                            case 'ko':
                                $folders['ko'] ='한국어';
                                break;

                            case 'en':
                                $folders['en'] = 'English' ; 
                                break;

                            case 'tl':
                                $folders['tl'] = 'Tagalog' ;
                                break;

                            case 'cs':
                                $folders['cs'] = 'Český' ;
                                break;

                            case 'da':
                                $folders['da'] = 'Dansk' ;
                                break;

                            case 'hu':
                                $folders['hu'] = 'Magyar' ;
                                break;

                            case 'it':
                                $folders['it'] = 'Italiano' ;
                                break;

                            case 'fi':
                                $folders['fi'] = 'Suomi' ;
                                break;

                            case 'mx':
                                $folders['mx'] = 'Español (MX)' ;
                                break;

                            case 'vi':
                                $folders['vi'] = 'Tiếng Việt' ;
                                break;

                            case 'ca':
                                $folders['ca'] = 'Catalan' ;
                                break;   

                            case 'el':
                                $folders['el'] = 'Greek';
                                break;

                            case 'sr-latn':
                                $folders['sr-latn'] = 'Srpski';
                                break;

                            case 'id':
                                $folders['id'] = 'Bahasa Indonesia' ;
                                break;

                            case 'nl':
                                $folders['nl'] = 'Dutch';
                                break;


                            case 'pt-pt':
                                $folders['pt-pt'] = 'Português' ;
                                break;

                            case 'ar':
                                $folders['ar'] = 'العربية' ;
                                break;

                            case 'ro':
                                $folders['ro'] = 'Română' ;
                                break;
                            
                            case 'tr':
                                $folders['tr'] = 'Türkçe' ;
                                break;

                            case 'lb':
                                $folders['lb'] = 'Luxembourgish' ;
                                break;

                            case 'ru':
                                $folders['ru'] = 'русский язык';
                                break;

                            case 'nb':
                                $folders['nb'] = 'Norwegian Bokmål';
                                break;

                            case 'ur':
                                $folders['ur'] = 'اردو' ;
                                break;

                            case 'sv':
                                $folders['sv'] = 'Svenska' ;
                                break;

                            case 'th':
                                $folders['th'] = 'ไทย' ;
                                break;

                        }
                       
                    }
                }
            } 
        } 
            
        return $folders;
    }

    public function definedLanguages(){        

            if($this->geoLangSelected){
                return array(
                    "active" => $this->targetLanguage,
                    "active_lang" =>  $this->languages()[$this->targetLanguage],
                    "languages" => $this->languages()
                );
            }else if (isset($_SESSION['lang'])){
                return array(
                    "active" => $_SESSION['lang'],
                    "active_lang" =>  $this->languages()[$_SESSION['lang']],
                    "languages" => $this->languages()
                );
            }else{
                $browserLangSelect=$this->browserLangDefault ?? $this->targetLanguage;
                return array(
                    "active" => (isset($_GET['lang'])) ? $_GET['lang'] : $browserLangSelect,
                    "active_lang" => (isset($_GET['lang']) && $this->languages()[$_GET['lang']]!=null) ? $this->languages()[$_GET['lang']]: $this->languages()[$browserLangSelect],
                    "languages" =>$this->languages()
                );
            }
        
    }

    public function requestURI($removeFile=true){

        $uri = parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH);

        // Split into segments
        $parts = explode('/', trim($uri, '/'));

        // If last segment looks like a filename (contains a dot), remove it
        if ((strpos(end($parts), '.') !== false || strpos(end($parts),'integrated') !==false) && $removeFile) {
            array_pop($parts);
        }else if (!$removeFile && strpos(end($parts),'integrated') !==false){
            array_pop($parts);
        }
       
        return (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://$_SERVER[HTTP_HOST]/".((implode("/",$parts)!=="") ? implode("/",$parts)."/" : "") ;
       
       
    }

    public function funnelPage(){
        // Get the current path (e.g., /glucovitaflow/upsell.php)
        $path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

        // Get the basename (e.g., upsell.php)
        $filename = basename($path);
       
        //check if there .php extension
        if(!str_contains($filename, ".php")){
            return "index";
        }
        // Remove the .php extension (e.g., upsell)
        $pageName = pathinfo($filename, PATHINFO_FILENAME);
        return $pageName;
    }

    private function upsellPageIndexPosition($filename){
        $index = -1;
        foreach ($this->upsells as $key => $step) {
            if ($step['page'] === $filename) {
                $index = $key+1;
                break;
            }
        }
        return $index;
    }

    public function nextFunnelPage($curPage=""){
        if($curPage==""){
            $curPage=$this->funnelPage();
        }
        foreach ($this->upsells as $page) {
            if (isset($page['page']) && $page['page'] === $curPage) {
                return $page; // Return the whole sub-array
            }
        }
        return null; // If not found
    }

    /**
     * Returns the downsell-specific Everflow event id ONLY when the product just
     * accepted on $page is that funnel's no-thanks popup downsell (any configured
     * productId other than productIds[0], which is always the main upsell) and a
     * downsellEverflowEventId is configured for it (currently US config only).
     * Otherwise null, meaning the normal upsell event id should be used.
     *
     * Pages with independently-selectable product lines (e.g. big-mini-cutting-board's
     * big/mini, each with its own upsell AND downsell event id, or any future page built
     * the same way) define BOTH productGroups (group name => that group's product ids,
     * already used elsewhere to build the page) AND groupEverflowEventIds (the SAME group
     * names => that group's own Everflow event id). The ordered product is matched against
     * each group by id, and that group's own event id is returned - group names are never
     * hardcoded here, so this works for any page's own naming (big/mini, productA/productB,
     * whatever a given funnel uses), not just this one. Without groupEverflowEventIds, every
     * non-main product previously fell back to the single downsellEverflowEventId regardless
     * of which one was actually ordered (e.g. ordering the mini downsell fired big's event).
     *
     * Relies on $_SESSION['stored_products_order_'][...]['product1_id'], which is
     * set from the (popup-swapped) _product_order hidden input on every upsell import.
     */
    public function resolveDownsellEverflowEventId($page=""){
        $funnel = $this->nextFunnelPage($page);
        if (!$funnel || !isset($funnel['downsellEverflowEventId'])) {
            return null;
        }
        $mainPid    = $funnel['productIds'][0] ?? null;
        $orderedPid = $_SESSION["stored_products_order_".$this->campaignId]["product1_id"] ?? null;
        if ($orderedPid === null || $mainPid === null || (string)$orderedPid === (string)$mainPid) {
            return null;
        }

        if (isset($funnel['productGroups'], $funnel['groupEverflowEventIds'])) {
            foreach ($funnel['productGroups'] as $group => $ids) {
                if (in_array((string)$orderedPid, array_map('strval', $ids), true) && isset($funnel['groupEverflowEventIds'][$group])) {
                    return $funnel['groupEverflowEventIds'][$group];
                }
            }
        }

        return $funnel['downsellEverflowEventId'];
    }

    public function getDescriptor($productId=""){
        if(isset($_SESSION['order_data_'.$this->campaignId]['items']) && $productId!==""){
            $filtered = array_values(array_filter($_SESSION['order_data_'.$this->campaignId]['items'], function($item) use ($productId) {
                    return $item->productId == $productId;
            }));
            return isset($filtered[0]) ? ($filtered[0]->descriptor ?? '') : '';
        }else{
            return "";
        }
    }

    public function requestMethod(){
        $request_method = $_SERVER["REQUEST_METHOD"];

        switch ($request_method) {           
            case 'POST':
                $this->handlePOST();
                break;
            default:
                http_response_code(405);
                echo json_encode([
                    "result" => "ERROR",
                    "message" => "Method Not Allowed"
                ]);
        }
    }  

    public function ipifyFetch(){
        $ch = curl_init("https://api.ipify.org?format=json");
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        $response = curl_exec($ch);
        curl_close($ch);
        $data = json_decode($response, true);
        $clientIp = $data['ip'] ?? '';

        return $clientIp;
    }

    private function targetCurrency($countryCode, $currencyCode=""){
        if($_SERVER['REQUEST_METHOD']==="GET" && isset($_SESSION["manualCurrency"])){
            if(!isset($_GET['orderId']) && !isset($_GET['token'])){ //upsell pages have an orderid, meaning payment using paypal
                //remove or unset session if not upsell
                 unset($_SESSION["manualCurrency"]);   
            }else{
                //retain the country_code if upsell
                $currencyCode=strtoupper($_SESSION["manualCurrency"]);
            }                 
        }

        //for post request
        if(isset($_SESSION["manualCurrency"]) && $_SERVER['REQUEST_METHOD']==="POST"){
            $currencyCode=strtoupper($_SESSION["manualCurrency"]);
        }else{
            $_SESSION["manualCurrency"]=strtolower($currencyCode);
        }
       
        $file = BASEPATH .'/integrated/config_' . strtolower($countryCode) . '_'.strtolower($currencyCode).'.php';  

        if (is_file($file)) {
           $_SESSION["manualCurrency"]=strtolower($currencyCode);
           return (object) array('userCountry'=> strtolower($countryCode),
                                 'userCountryTargetCurrency' =>  strtolower($countryCode) . '_'.strtolower($currencyCode));         
        } else{
           return (object) array('userCountry'=> strtolower($countryCode),
                                 'userCountryTargetCurrency' =>  strtolower($countryCode));
        }
    }

    public function getUserCountry($allowedCountries){
        $serverName = $_SERVER['SERVER_NAME'] ?? '';
        // If running on localhost or 127.0.0.1 → development
        if (!in_array($serverName, ['localhost', '127.0.0.1'])) {  
            $loc = $_SERVER['HTTP_CF_IPCOUNTRY']?? $_SERVER['GEOIP_COUNTRY_CODE'] ??  $this->default_country;
        // } else if (isset($_SESSION['sessionCountry'])) {
        //     // On localhost, reuse the session country to avoid hitting Cloudflare on every request
        //     $loc = strtoupper($_SESSION['sessionCountry']);
        } else {
            $url = "https://www.cloudflare.com/cdn-cgi/trace";
            // Initialize cURL
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 5);

            $trace = curl_exec($ch);
            curl_close($ch);

            
            if ($trace === false) {
                $loc= $this->default_country;
            }else{
                // Parse same as above
                $lines = explode("\n", trim($trace));
                $data = [];
                foreach ($lines as $line) {
                    $parts = explode("=", $line, 2);
                    if (count($parts) === 2) {
                        $data[$parts[0]] = $parts[1];
                    }
                }

                $loc = $data['loc'];
            }
            
        }  

        $country_code =  in_array($loc ?? $this->default_country, $allowedCountries, true)? $loc: $this->default_country;
        if((isset($_GET['country_code']) && $_GET['country_code']!="" && in_array(strtoupper($_GET['country_code']), $allowedCountries, true))){
            $country_code=strtoupper($_GET['country_code']);        
        }else if($_SERVER['REQUEST_METHOD']==="GET" && isset($_SESSION["sessionCountry"])){
            if(!isset($_GET['orderId']) && !isset($_GET['token'])){ //upsell pages have an orderid, meaning payment using paypal
                //remove or unset session if not upsell
                 unset($_SESSION["sessionCountry"]);   
            }else{
                //retain the country_code if upsell
                $country_code=strtoupper($_SESSION["sessionCountry"]);
            }
                 
        }
        
        
        //for post request
        if(isset($_SESSION["sessionCountry"]) && $_SERVER['REQUEST_METHOD']==="POST"){
            $country_code=strtoupper($_SESSION["sessionCountry"]);
        }else{
            $_SESSION["sessionCountry"]=strtolower($country_code);
        }

        $this->sessionCountry=strtolower($country_code);       

        $this->getCountryName($country_code); 

        return $this->targetCurrency($country_code, $_GET['currency_']);
    }

    public function getCountryName($country_code){
        switch ($country_code){

            case "US":
                $this->countryName= "United States";
                break;
            
            case "PL":
                $this->countryName= "Poland";
                break;

            case "JP":
                $this->countryName= "Japan";
                break;

            case "DE":
                $this->countryName= "Germany";
                break;

            case "CA":
                $this->countryName= "Canada";
                break;

            case "CH":
                $this->countryName= "Switzerland";
                break;

            case "AT":
                $this->countryName= "Austria";
                break;
            case "PT":
                $this->countryName= "Portugal";
                break;

            case "BR":
                $this->countryName= "Brazil";
                break;

            case "AU":
                $this->countryName= "Australia";
                break;

            case "GB":
                $this->countryName= "United Kingdom";
                break;

            case "NZ":
                $this->countryName= "New Zealand";
                break;

            case "IE":
                $this->countryName= "Ireland";
                break;

            case "PH":
                $this->countryName= "Philippines";
                break;

            case "SG":
                $this->countryName= "Singapore";
                break;

            case "IN":
                $this->countryName= "India";
                break;
            
            case "FR":
                $this->countryName= "France";
                break;

            case "ES":
                $this->countryName= "Spain";
                break;

            case "HK":
                $this->countryName= "Hong Kong";
                break;
            
            case "MY":
                $this->countryName= "Malaysia";
                break;

            case "TW":
                $this->countryName= "Taiwan";
                break;

            case "SE":
                $this->countryName= "Sweden";
                break;

            case "MO":
                $this->countryName= "Macao";
                break;
            
            case "LU":
                $this->countryName= "Luxembourg";
                break;

            case "BE":
                $this->countryName= "Belgium";
                break;

            case "MC":
                $this->countryName= "Monaco";
                break;
            
            case "TH":
                $this->countryName= "Thailand";
                break;  
                
            case "KR":
                $this->countryName= "South Korea";
                break; 
            
            case "NL":
                $this->countryName= "Netherlands";
                break; 

            case "MX":
                $this->countryName= "Mexico";
                break;

            case "DK":
                $this->countryName= "Denmark";
                break;

            case "CZ":
                $this->countryName= "Czech Republic";
                break;

            case "HU":
                $this->countryName= "Hungary";
                break;

            case "IT":
                $this->countryName= "Italy";
                break;

            case "GR":
                $this->countryName= "Greece";
                break;
                
            case "RS":
                $this->countryName= "Serbia";
                break;

            case "FI":
                $this->countryName= "Finland";
                break;

            case "VN":
                $this->countryName= "Vietnam";
                break;

            case "ID":
                $this->countryName= "Indonesia";
                break;

            case "IT":
                $this->countryName= "Italy";
                break;

            case "NO":
                $this->countryName= "Norway";
                break;

            case "QA":
                $this->countryName= "Qatar";
                break;

            case "RO":
                $this->countryName= "Romania";
                break;

            case "TR":
                $this->countryName= "Turkey";
                break;

            case "PK":
                $this->countryName= "Pakistan";
                break;
            default:
                $this->countryName= "United States";
                break;                

        }
    }

    public function getClientIp(): string {
        // Get the default remote IP address
        $ipAddress = $_SERVER['REMOTE_ADDR'] ?? '';

        // Check for X-Forwarded-For header (can contain multiple IPs)
        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            // Take the first IP in the list
            $forwardedFor = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
            $firstIp = trim($forwardedFor[0]);
            if (!empty($firstIp)) {
                $ipAddress = $firstIp;
            }
        }

        // If still empty, check for X-Real-IP header
        if (empty($ipAddress) && !empty($_SERVER['HTTP_X_REAL_IP'])) {
            $ipAddress = $_SERVER['HTTP_X_REAL_IP'];
        }else if(empty($ipAddress)){
            $ipAddress = $_SERVER['HTTP_CF_CONNECTING_IP'];
        }

        // Validate and return a clean IP string (IPv4 or IPv6)
        return filter_var($ipAddress, FILTER_VALIDATE_IP) ? $ipAddress : '';
    }

    public function landers_clicks_import($params="",$setInvalidView=true){
        if (session_status() == PHP_SESSION_ACTIVE) {	
         
            if (!isset($_SESSION["affId"]) || (isset($_GET["affId"]) && $_SESSION['affId']!=$_GET["affId"])) {               
                $_SESSION['affId'] = $_GET["affId"];
            }else if (!isset($_SESSION["affId"]) || (isset($_GET["affid"]) && $_SESSION['affId']!=$_GET["affid"])) {           
                $_SESSION['affId'] = $_GET["affid"];
            }
            
            if (!isset($_SESSION["c1"]) || (isset($_GET["c1"]) && $_SESSION['c1']!=$_GET["c1"])) {
                $_SESSION["c1"] = $_GET["c1"];
            }
            
            if (!isset($_SESSION["c2"]) || (isset($_GET["c2"]) && $_SESSION['c2']!=$_GET["c2"])) {
                $_SESSION["c2"] = $_GET["c2"];
            }
            
            if (!isset($_SESSION["c3"]) || (isset($_GET["c3"]) && $_SESSION['c3']!=$_GET["c3"])) {
                $_SESSION["c3"] = $_GET["c3"];
            }

            if (!isset($_SESSION["sub5"]) || (isset($_GET["sub5"]) && $_SESSION['sub5']!=$_GET["sub5"])) {
                $_SESSION["sub5"] = $_GET["sub5"];
            }

            //sub8 for holiday banner
            if (!isset($_SESSION["sub8"]) || (isset($_GET["sub8"]) && $_SESSION['sub8']!=$_GET["sub8"])) {
                $_SESSION["sub8"] = $_GET["sub8"];
            }

            //sub9 for dynamic headlines
            if (!isset($_SESSION["sub9"]) || (isset($_GET["sub9"]) && $_SESSION['sub9']!=$_GET["sub9"])) {
                $_SESSION["sub9"] = $_GET["sub9"];
            }

            if (!isset($_SESSION["custom_config"]) || (isset($_GET["custom_config"]) && $_SESSION['custom_config']!=$_GET["custom_config"])) {
                $_SESSION["custom_config"] = $_GET["custom_config"];
            }
         
         
            $pageType="";
            //get pageType through filenames 
            if($this->funnelPage()=="checkout"  || 
                $this->funnelPage() =="payment" || 
                ($this->checkoutType=="onePage" && $this->funnelPage() =="index")){  
             
                if(isset($_SESSION["step2"]))  { //check basin hingbalik na sya og order kun exists step2 reset session_id
                    unset($_SESSION['session_id_'.$this->campaignId]);
                    unset( $_SESSION["step2"]); //remove session step2
                    unset($_SESSION['order_id_'.$this->campaignId]); 
                    
                    //unset affiliate stored parameters
                    unset($_SESSION['affId']);
                    unset($_SESSION["c1"]);
                    unset($_SESSION["c2"]);
                    unset($_SESSION["c3"]);
                    unset($_SESSION["sub5"]);

                    //custom_config kun naay lain nga setup nga ila gusto itarget tas naa nay existing
                    unset($_SESSION["custom_config"]);
                }  

                $pageType="checkoutPage";
            }else if($this->funnelPage()=="thankyou"){
                //unset($_SESSION['session_id_'.$this->campaignId]); //end of transaction reset session_id
                $pageType="thankyouPage";
               
            }else{
               
                $index=$this->upsellPageIndexPosition($this->funnelPage());
                if($index!=-1){
                    $_SESSION["step2"]=true; //this is to indicate that it proceed from checkout                                 
                    $pageType="upsellPage".$index;
                    
                }else{
                    $pageType="leadPage";  
                    if(isset($_SESSION["step2"]))  { //check basin hingbalik na sya og order kun exists step2 reset session_id
                        unset($_SESSION['session_id_'.$this->campaignId]);
                        unset( $_SESSION["step2"]); //remove session step2
                        unset($_SESSION['order_id_'.$this->campaignId]); 

                        //unset affiliate stored parameters
                        unset($_SESSION['affId']);
                        unset($_SESSION["c1"]);
                        unset($_SESSION["c2"]);
                        unset($_SESSION["c3"]);
                        unset($_SESSION["sub5"]);
                    }                           
                }
            }
            
            $this->currentPageType=$pageType;
            $uri = $_SERVER["REQUEST_URI"];
            
            $queryString = parse_url($uri, PHP_URL_QUERY);
            $urlPath = $queryString ? '?' . $queryString : '';
            if(strpos(basename(parse_url($uri, PHP_URL_PATH)), ".php") !==false ){
                $urlPath = basename(parse_url($uri, PHP_URL_PATH)).$urlPath;
            }
            $params=array(
				"affId" 			=> $_SESSION["affId"],
				"sourceValue1" 	    => $_SESSION["c1"],
				"sourceValue2" 	    => $_SESSION["c2"],
				"sourceValue3" 	    => $_SESSION["c3"],
                "campaignId" 		=> $this->campaignId,
                "sessionId"         => $_SESSION['session_id_'.$this->campaignId],
				"pageType"			=> $pageType,
				"ipAddress" 		=> $this->getClientIp(),				
				"userAgent" 		=> isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : "",
				"requestUri" 		=> urlencode($this->requestURI().$urlPath)
			);

            
            //refresh track url kun naay bag-ong tracking params sa lead/checkout page bisan naa nay existing session_id
            $hasTrackingParams = $queryString && (isset($_GET['affId']) || isset($_GET['affid']) || isset($_GET['c1']));
            $isEntryPage = in_array($pageType, ["leadPage", "checkoutPage"]);

            if(!isset($_SESSION['session_id_'.$this->campaignId])){
                unset($params['sessionId']);
                $_SESSION['first_landpage_'.$this->campaignId]=preg_replace('#/$#', '', $this->requestURI().$urlPath);
            }else if($hasTrackingParams && $isEntryPage){
                $_SESSION['first_landpage_'.$this->campaignId]=preg_replace('#/$#', '', $this->requestURI().$urlPath);
            }

            if($pageType!=="thankyouPage"){
                $resp=$this->import_click($params);
                $resp_decode = json_decode($resp);
            
                if($resp_decode->result=="SUCCESS"){
                    $_SESSION['session_id_'.$this->campaignId] = $resp_decode->message->sessionId;                    
                }
            }            
            $this->invalidView(setInvalidView:$setInvalidView);
	    }
    }

    public function upsellPageNumber(){ 
        return $this->upsellPageIndexPosition($this->funnelPage());
    }

    public function totalUpsellPage(){ 
        return count($this->upsells);
    }

    private function messageCheck($message,$result){
        $decline=false;

        if (isset($message) && is_object($message)) { 
           
            foreach ($message as $key => $value) {  
                $translated = $this->deepLTranslate($value);
                $translatedKey = $this->deepLTranslate($key);
                
                if (stripos($value, 'decline') !== false) {
                    $decline=true;
                }

                unset($message->$key);
                $message->$translatedKey = $translated;
                           
            }            
            echo json_encode([
                "result" => $result,
                "message" => $message,
                "decline" => $decline
            ]); 
        }else{  
            if (stripos($message, 'decline') !== false) {
                    $decline=true;
            }         
            
            echo json_encode([
                "result" => $result,
                "message" => $this->deepLTranslate($message),
                "decline" => $decline
            ]);
        }
    }

    public function leads_import($data){   
        $data["campaignId"] = $this->campaignId; 
        //$data['sessionId'] = $_SESSION['session_id_'.$this->campaignId];
        $data['custom_order_language']=$this->targetLanguage; //send to api the selected language
        $resp=$this->import_lead($data);
        $resp_decode = json_decode($resp);
    
        if($resp_decode->result=="SUCCESS"){ 
            $_SESSION['order_id_'.$this->campaignId] = $resp_decode->message->orderId;  
            echo $resp;
        } else if($resp_decode->result=="ERROR"){
           // echo $resp;
            //$this->messageCheck($resp_decode->message,$resp_decode->result);
        }
    }

    public function link($path){

        if($_SERVER['QUERY_STRING']!=""){
            $params = $_GET;
            $query = http_build_query($params);
            return $path."?".$query;
        }else{
            return $path;
        }
    }

    public function query_customer_order(){
        if(isset($_GET['orderId'])){
            $cacheKey = 'order_cache_' . $this->campaignId . '_' . $_GET['orderId'];
            if (isset($_SESSION[$cacheKey])) {
                $resp = unserialize($_SESSION[$cacheKey]);
            } else {
                $resp = $this->get_order(
                    $_GET['orderId'],
                    $_SESSION['order_data_'.$this->campaignId]['emailAddress'],
                    $_SESSION['order_data_'.$this->campaignId]['campaignId']
                );
                if ($resp !== null) {
                    $_SESSION[$cacheKey] = serialize($resp);
                }
            }

            $this->currencySymbol=$resp->currencySymbol; //currency at thankyou page
            
            return $resp;
        }else{
            if(!isset($_GET["gtmetrix"])){
                header("Location: ".$this->requestURI());
                exit;
            }

        }
    }
    
    public function campaign_query(){
        $resp=$this->get_campaign($this->campaignId);
        echo $resp;
    }

    private function extractOrders($data){
        $result=[];

        unset($_SESSION["stored_products_order_".$this->campaignId]); //reset;
        $_SESSION["stored_products_order_".$this->campaignId] = [];

        foreach ($data as $index => $product){

            foreach($product as $key => $value){
                switch($key){
                    case "productId":
                        $result["product".($index+1)."_id"] = $value;
                        //used value once redirected to the page
                        $_SESSION["stored_products_order_".$this->campaignId]["product".($index+1)."_id"] = $value;
                        break;
                    case "quantity":
                          $result["product".($index+1)."_qty"] = $value;
                          $_SESSION["stored_products_order_".$this->campaignId]["product".($index+1)."_qty"] = $value;                    
                        break;
                    case "shippingprice":
                        $result["product".($index+1)."_shipPrice"] = $value;
                        $_SESSION["stored_products_order_".$this->campaignId]["product".($index+1)."_shipPrice"] =  $value;
                        break;
                    case "variantid":
                        $result["variant".($index+1)."_id"] = $value;
                        $_SESSION["stored_products_order_".$this->campaignId]["variant".($index+1)."_id"] = $value;
                        break;
                    case "price":
                        $result["product".($index+1)."_price"] = $value;
                        $_SESSION["stored_products_order_".$this->campaignId]["product".($index+1)."_price"] = $value;
                        break;
                    case "type":
                        //this is to store main order product for the following upsells pages
                        if($value==="main"){
                            if(isset($product['overrideQty'])){
                                 $result['mainProductQty'] = $product['overrideQty'];
                            }else{
                                 $result['mainProductQty'] = $product['quantity'];
                            }
                                                     
                            $result['mainProductId'] = $product['productId'];
                            $_SESSION['mainProductQty_'.$this->campaignId] = $result['mainProductQty'];
                            $_SESSION['mainProductId_'.$this->campaignId] = $result['mainProductId'];
                        }
                        break;
                    
                }
            }
        }
        //added custom descriptor
        if(isset($this->customDescriptor) && $this->customDescriptor!=""){
             $result['customDescriptor'] = $this->customDescriptor;            
        }
        return $result;
    }

    private function paypal_transaction_confirm($data){
         $data["campaignId"] = $this->campaignId; 
         $data["paypalBillerId"]=$_SESSION['order_data_'.$this->campaignId]['paypalBillerId'];
         $data['couponCode'] = $_SESSION['order_data_'.$this->campaignId]['couponCode'];
         $data['shipProfileId'] = $_SESSION['order_data_'.$this->campaignId]['shipProfileId'];        
         $data['custom1'] = $_SESSION['order_data_'.$this->campaignId]["custom1"];
        
         //sessionId and orderId
         $data['sessionId'] = $_SESSION['session_id_'.$this->campaignId];
         if(isset($_SESSION['order_id_'.$this->campaignId])){
            $data['orderId']=$_SESSION['order_id_'.$this->campaignId];
         }

         $data['custom_order_track_url']=$_SESSION['first_landpage_'.$this->campaignId]; //track url 
         $data['custom_order_language']=$this->targetLanguage; //send to api the selected language

         $data=array_merge($data,$this->extractOrders($_SESSION['order_data_'.$this->campaignId]['orderProducts'])); //orders         
         unset($data['products']);
        
        $data=$this->customFields($data);
        $resp=$this->confirm_paypal($data);
        $resp_decode = json_decode($resp);
        $checkDup_order = $this->check_duplicate_order($resp_decode->message->customerId); //check previous

        if($resp_decode->result=="SUCCESS"){             

            $_SESSION['order_data_'.$this->campaignId]["firstName"]= $resp_decode->message->shipFirstName;
            $_SESSION['order_data_'.$this->campaignId]["lastName"]= $resp_decode->message->shipLastName;
            $_SESSION['order_data_'.$this->campaignId]["emailAddress"]= $resp_decode->message->emailAddress;
            $_SESSION['order_data_'.$this->campaignId]["orderId"]= $resp_decode->message->orderId;           
            $_SESSION['order_data_'.$this->campaignId]["items"]= $resp_decode->message->items;

            unset($_SESSION['token']); //clear token in every successful purchase     
            $resp_decode->message->nextPage = "/".$this->upsells[0]['page'].".php";
            $resp_decode->message->addOnTotal = $_SESSION['order_data_'.$this->campaignId]['addOnTotal'];
            $resp_decode->message->testmode = $data['testmode'];
            $resp_decode->message->country_code = $_SESSION['sessionCountry'];
            $resp_decode->message->custom_config = $_SESSION['custom_config'];
            
            if(!isset($data['testmode'])){
                unset($resp_decode->message->testmode);
            }

            if(!isset($data['lang'])){
                unset($resp_decode->message->lang);
            } else if(isset($_SESSION['lang'])){
                $resp_decode->message->lang = $_SESSION['lang'];
            } else if($data['lang']!="") {
                $resp_decode->message->lang = $data['lang'];
            } else{
                $resp_decode->message->lang = $this->targetLanguage;
            }

            
        }

        if($resp_decode->result=="ERROR"){
                $this->messageCheck($resp_decode->message,$resp_decode->result);
        }else{
                $resp_decode=$this->logDuplicateOrder($checkDup_order,$resp_decode);//log duplicate
                echo json_encode([
                    "result" => $resp_decode->result,
                    "message" => $resp_decode->message
                ]);              
        }

    }
   
    private function get_paypalURL($data){
        $data["campaignId"] = $this->campaignId; 
        $data["paySource"]="PAYPAL"; 
      
        //sessionId and orderId
        $data['sessionId'] = $_SESSION['session_id_'.$this->campaignId];
        if(isset($_SESSION['order_id_'.$this->campaignId])){
            $data['orderId']=$_SESSION['order_id_'.$this->campaignId];
        }

        $data['userAgent']=$_SERVER['HTTP_USER_AGENT'];
        if ($data["testmode"]=="true" || $data["testmode"]==true){
            $data["paypalBillerId"]=$this->paypalSandboxId;
        } else {
            $data["paypalBillerId"]=$this->paypalProductionId;
        }
          
        $data=array_merge($data,$this->extractOrders($data['products'])); //orders
        $orderProducts = $data["products"];
        unset($data['products']);

        $data=$this->customFields($data);
        $resp=$this->import_order($data);
        $resp_decode = json_decode($resp);

        if($resp_decode->result=="SUCCESS"){ 
            unset($_SESSION['order_data_'.$this->campaignId]); //clear order data first

            $_SESSION['order_data_'.$this->campaignId] =[
                "campaignId" => $this->campaignId,                
                "mainProductQty" => $data['mainProductQty'],
                "mainProductId" => $data['mainProductId'],
                "mainProductPrice" => $data['mainProductPrice'],
                "paySource" => $data["paySource"],
                "orderProducts" => $orderProducts,
                "couponCode"=> $data['couponCode'],
                "shipProfileId"=> $data['shipProfileId'],
                "marketingOptIn"=> $data['marketingOptIn'],
                "custom1"=> $data['custom1'],
                "paypalBillerId" =>$data["paypalBillerId"],
                "addOnTotal" =>$data['addOnTotal'],
              
            ];
        }
        
        if($resp_decode->result=="ERROR"){
                $this->messageCheck($resp_decode->message,$resp_decode->result);
        }else{
                echo json_encode([
                    "result" => $resp_decode->result,
                     "message" => $resp_decode->message
                ]);              
        }
       
    }

    private function get_paypalURL_direct_api($data){
        $data["campaignId"] = $this->campaignId; 
        $data["paySource"]="PAYPAL"; 
        
        //sessionId and orderId
        $data['sessionId']=$_SESSION['session_id_'.$this->campaignId];
        if(isset($_SESSION['order_id_'.$this->campaignId])){
            $data['orderId']=$_SESSION['order_id_'.$this->campaignId];
        }


        $data['userAgent']=$_SERVER['HTTP_USER_AGENT'];
        if ($data["testmode"]=="true" || $data["testmode"]==true){
            $data["forceMerchantId"]=$this->paypalSandboxId;
        } else {
            $data["forceMerchantId"]=$this->paypalProductionId;
        }
          
        $data=array_merge($data,$this->extractOrders($data['products'])); //orders
        $orderProducts = $data["products"];
        unset($data['products']);

        $data=$this->customFields($data);
        $resp=$this->import_order($data);
        $resp_decode = json_decode($resp);

        if($resp_decode->result=="SUCCESS"){ 
            unset($_SESSION['order_data_'.$this->campaignId]); //clear order data first

            $_SESSION['order_data_'.$this->campaignId] =[
                "campaignId" => $this->campaignId,                
                "mainProductQty" => $data['mainProductQty'],
                "mainProductId" => $data['mainProductId'],
                "mainProductPrice" => $data['mainProductPrice'],
                "paySource" => $data["paySource"],
                "orderProducts" => $orderProducts,
                "couponCode"=> $data['couponCode'],
                "shipProfileId"=> $data['shipProfileId'],
                "marketingOptIn"=> $data['marketingOptIn'],
                "custom1"=> $data['custom1'],
                "paypalBillerId" =>$data["paypalBillerId"],
                "addOnTotal" =>$data['addOnTotal'],
              
            ];
        }

        if($resp_decode->result=="ERROR"){
            $this->messageCheck($resp_decode->message,$resp_decode->result);
        }else{
            echo json_encode([
                "result" => $resp_decode->result,
                "message" => $resp_decode->message
            ]);              
        }
    }

    /**
     * Posts a Stripe wallet charge that succeeded but whose Checkout Champ import returned ERROR
     * (customer was charged, no CRM order) to api.melarapro.com/wallet-logs/import-error.php.
     * Needs MELARA_API_KEY (optional MELARA_API_URL) in .env. Never throws so it can't break the checkout response.
     */
    private function logWalletImportError($importType, $data, $resp, $paymentIntent, $stripeCustomerId){
        try {
            $apiKey = getenv('MELARA_API_KEY') ?? "SHOP-STRIPE-LOGS";
            if (!$apiKey) {
                error_log("logWalletImportError: MELARA_API_KEY not set, PaymentIntent ".$paymentIntent->id." not logged");
                return;
            }

            $respDecode = json_decode($resp);
            $payload = [
                'site'                  => $_SERVER['HTTP_HOST'] ?? '',
                'import_type'           => $importType,
                'campaign_id'           => $this->campaignId,
                'session_id'            => $data['sessionId'] ?? ($_SESSION['session_id_'.$this->campaignId] ?? null),
                'order_id'              => $data['orderId'] ?? null,
                'pay_source'            => $data['paySource'] ?? null,
                'payment_intent_id'     => $paymentIntent->id,
                'payment_intent_status' => $paymentIntent->status,
                'stripe_customer_id'    => $stripeCustomerId,
                'amount'                => $paymentIntent->amount,
                'currency'              => $paymentIntent->currency,
                'email'                 => $data['emailAddress'] ?? ($data['email'] ?? null),
                'testmode'              => (!empty($data['testmode']) && $data['testmode'] !== 'false'),
                'error_message'         => $respDecode->message ?? $resp,
                'request_data'          => $data,
                'response_data'         => $resp
            ];

            $ch = curl_init(rtrim(getenv('MELARA_API_URL') ?: 'https://api.melarapro.com', '/').'/wallet-logs/import-error.php');
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'X-API-Key: '.$apiKey],
                CURLOPT_TIMEOUT        => 10,
                CURLOPT_PROXY          => ""
            ]);
            $body = curl_exec($ch);
            $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlError = curl_error($ch);
            curl_close($ch);

            if ($body === false || $status !== 200) {
                error_log("logWalletImportError: API log failed for PaymentIntent ".$paymentIntent->id." (HTTP ".$status.") ".($curlError ?: $body));
            }
        } catch (\Throwable $e) {
            error_log("logWalletImportError: failed to log PaymentIntent ".$paymentIntent->id.": ".$e->getMessage());
        }
    }

    private function logDuplicateOrder($checkDup_order,$resp_decode){
            $checkDupDecode= json_decode($checkDup_order);
            
            //log duplicate order here
            if($checkDup_order!=null){
                $resp_decode->message->duplicateOrder = (($checkDupDecode->foundOrders > 1) ? true : false);
                if($resp_decode->message->duplicateOrder){
                    $this->customer_add_note(
                        array(
                            "customerId" =>$checkDupDecode->customerId,
                            "message" => "Order ID ".$resp_decode->message->orderId." is a duplicate order. Customer Id:".$checkDupDecode->customerId." placed order(s) within the last 30 days."
                        )
                    );                     
                }else{
                    unset($resp_decode->message->duplicateOrder);
                }          
            }

            return $resp_decode;
    }

    // Taiwan cash-on-delivery order (checkout-tw-cod.php, prepaidType COD): COC address fields per delivery type.
    //   field           HOME                                             store pickup (711 / FAMILY / HILIFE)
    //   shipAddress1    {street_address}, {unit}  (", {unit}" skipped    {chain} {tw_store_name}（{tw_store_id}）, chain = 7-ELEVEN / 全家 / 萊爾富
    //                   when empty)                                      e.g. 全家 台中惠中店（004114）; "（…）" skipped when the typed store has no number
    //   shipAddress2    district                                         tw_store_address; if empty, district
    //   shipCity        city                                             city
    //   shipState       empty                                            empty
    //   shipPostalCode  zip3                                             zip3
    //   shipCountry     TW                                               TW
    //   paySource       COD                                              COD
    // Input (integrated.js submitForm): shipAddress1 = street (store: chain line from the page), shipAddress2 = floor/unit
    // (store: store address), shipState = district, tw_* fields from integrated.js addTwStorePickup().
    // Card orders placed from the same page (custom_config tw_cod, Card selected -> config_tw.php) get the same
    // address fields, so a store pickup is still sent correctly; only paySource stays CREDITCARD.
    private function twCodAddress($data){
        $isCod = strtoupper((string)($data['prepaidType'] ?? '')) === 'COD';
        $isTwCodPage = $this->twCodFunnel;
        if((!$isCod && !$isTwCodPage) || strtoupper((string)($data['shipCountry'] ?? '')) !== 'TW'){
            return $data;
        }

        $district = trim((string)($data['shipState'] ?? ''));
        $type     = strtoupper(trim((string)($data['tw_delivery_type'] ?? 'HOME')));
        $chains   = ['711' => '7-ELEVEN', 'FAMILY' => '全家', 'HILIFE' => '萊爾富'];

        if(isset($chains[$type])){
            $name    = trim((string)($data['tw_store_name'] ?? ''));
            $storeId = trim((string)($data['tw_store_id'] ?? ''));        //text, leading zeros kept
            $address = trim((string)($data['tw_store_address'] ?? ''));
            if($name !== ''){
                $data['shipAddress1'] = $chains[$type] . ' ' . $name . ($storeId !== '' ? '（' . $storeId . '）' : '');
            }
            $data['shipAddress2'] = ($address !== '') ? $address : $district;
        } else {
            $street = trim((string)($data['shipAddress1'] ?? ''));
            $unit   = trim((string)($data['shipAddress2'] ?? ''));
            $data['shipAddress1'] = $street . ($unit !== '' ? ', ' . $unit : '');
            $data['shipAddress2'] = $district;
        }
        if($isCod){
            unset( $data['prepaidType']);
            $data['paySource'] = 'COD';
        }
        return $data;
    }

    private function customFields($data){

        if(isset($data['cpf'])){
            $data['custom_order_brazil_cpf']= $data['cpf'];          
        }

        if(isset($data['consigneeId'])){
            $data['custom_order_consigneeId']= $data['consigneeId'];          
        }
        
        if(isset($data['pccc'])){
            $data['custom_order_personal_customs_clearance_code']= $data['pccc'];          
        }       


        if(isset($data['barangay'])){
            $data['custom_order_barangay']= $data['barangay'];
        }

        if(isset($data['houseno'])){
            if(isset($data['shipAddress1']) && $data['shipAddress1']!=""){
                    $data['shipAddress1']=$data['shipAddress1'].", ". $data['houseno'];
            }
            
            if(isset($data['shipCountry']) && $data['shipCountry']=="BR"){
                $data['custom_order_brazil_houseNo']= $data['houseno'];
            }else{ 
                $data['custom_order_houseNo']= $data['houseno'];
            }                      
        }

        if(isset($data['apt_unit'])){
            if(isset($data['shipCountry']) && $data['shipCountry']=="BR"){
                // BR: "{street}, {number} / {complement}, {bairro}" - complement is optional
                if(isset($data['shipAddress1']) && $data['shipAddress1']!="" && trim($data['apt_unit'])!=""){
                    $data['shipAddress1']=$data['shipAddress1']." / ". $data['apt_unit'];
                }
            }else if(isset($data['shipAddress1']) && $data['shipAddress1']!="" && trim($data['apt_unit'])!=""){
                    // optional field (MX, ID, ...) - skip when empty so the address doesn't get ", ,"
                    $data['shipAddress1']=$data['shipAddress1'].", ". $data['apt_unit'];
            }
            
            $data['custom_order_apt_unit']= $data['apt_unit'];                     
        }

        if(isset($data['barangay'])){
            if(isset($data['shipAddress1']) && $data['shipAddress1']!=""){
                    $data['shipAddress1']=$data['shipAddress1'].", Brgy. ". $data['barangay'];
            }                                 
        }        

        if(isset($data['bairro'])){
            if(isset($data['shipAddress2']) && $data['shipAddress2']!=""){
                $data['shipAddress2']=$data['shipAddress2'].", ". $data['bairro'];
            }else{
                 $data['shipAddress1']=$data['shipAddress1'].", ". $data['bairro'];
            }
            
            $data['custom_order_brazil_bairro']= $data['bairro'];          
        }

        if(isset($data['neighborhood'])){
            if(isset($data['shipCountry']) && $data['shipCountry']=="MX"){
                $data['shipAddress2']=$data['shipAddress2']." ". $data['neighborhood'];
            }else if(isset($data['shipCountry']) && $data['shipCountry']=="ID"){
                $data['shipAddress1']=$data['shipAddress1'].", ". $data['neighborhood'];
            }
            $data['custom_order_neighborhood']= $data['neighborhood'];
        }

        if(isset($data['rt']) || isset($data['rw'])){
            if(isset($data['rt']) && isset($data['rw'])){
                $data['shipAddress2']=$data['shipAddress2'].", RT ". $data['rt']."/ RW ". $data['rw'];   
                $data['custom_order_rt']= $data['rt'];
                $data['custom_order_rw']= $data['rw'];        
            } else if(isset($data['shipCountry']) && $data['shipCountry']=="ID"){
                $data['shipAddress2']=$data['shipAddress2'].", RT ". $data['rt'];
                $data['custom_order_rt']= $data['rt']; 
            } else if(isset($data['shipCountry']) && $data['shipCountry']=="ID"){
                $data['shipAddress2']=$data['shipAddress2'].", RW ". $data['rw'];
                $data['custom_order_rw']= $data['rw']; 
            }   
        }

       
        if(isset($data['district'])){           
            if(isset($data['shipCountry']) && $data['shipCountry']=="ID"){
                $data['shipAddress2']=$data['shipAddress2'].", ". $data['district'];
                $data['custom_order_district']= $data['district']; 
            }else{
                $data['custom_order_district']= $data['district']; 
            }                     
        }


        if(isset($data['village'])){
            if(isset($data['shipCountry']) && $data['shipCountry']=="ID"){
                $data['shipAddress2']=$data['shipAddress2']." ". $data['village'];
                $data['custom_order_village']= $data['village']; 
            }else{
                $data['custom_order_village']= $data['village'];
            }             
        } 

        if(isset($data['ward'])){           
                $data['custom_order_ward']= $data['ward'];
        }

        if(isset($data['county'])){
                $data['custom_order_county']= $data['county'];
        }

        if(isset($data['suburb']) && $data['suburb']!=""){
            if(isset($data['shipCountry']) && $data['shipCountry']=="NZ"){
                // shipAddress2 (unit) + suburb, comma-separated, skip whichever is empty -
                // e.g. "Apartment 2 Suite C, Dunedin North" or just "Dunedin North".
                if(isset($data['shipAddress2']) && $data['shipAddress2']!=""){
                    $data['shipAddress2']=$data['shipAddress2'].", ". $data['suburb'];
                }else{
                    $data['shipAddress2']=$data['suburb'];
                }
            }
            $data['custom_order_suburb']= $data['suburb'];
        }

        if(isset($data['tax_id'])){
            if($data['shipCountry']=="MX"){
                $data['custom_order_mx_rfc_curp']= $data['tax_id'];
            }else if($data['shipCountry']=="ID"){
                 $data['custom_order_id_npwp_nik']= $data['tax_id'];
            }else if($data['shipCountry']=="PK"){
                 $data['custom_order_identity_card_or_passport']= $data['tax_id'];
            }              
        }        

        if(isset($data['shipCountry']) && $data['shipCountry']=="VN"){
            if(!isset($data['shipPostalCode']) || $data['shipPostalCode']==""){
                $data['shipPostalCode']= (isset($data['postalCode']) && $data['postalCode']!="") ? $data['postalCode'] : "000000";
            }
            if(!isset($data['postalCode']) || $data['postalCode']==""){
                $data['postalCode']= (isset($data['shipPostalCode']) && $data['shipPostalCode']!="") ? $data['shipPostalCode'] : "000000";
            }
        }

        if(isset($_SESSION["affId"])){
            $data['affId']=$_SESSION["affId"];             
        }else{
            $data['affId']="";      
        }
        
        if(isset($_SESSION["c1"])){
            $data['sourceValue1']=$_SESSION["c1"]; 
        }else{
            $data['sourceValue1']="";
        }

        if(isset($_SESSION["c2"])){
            $data['sourceValue2']=$_SESSION["c2"]; 
        }else{
            $data['sourceValue2']="";
        }

        if(isset($_SESSION["c3"])){
            $data['sourceValue3']=$_SESSION["c3"]; 
        }else{
            $data['sourceValue3']="";
        }

        if(isset($_SESSION["sub5"])){
            $data['custom_order_sub5']= $_SESSION["sub5"];
        }

        //bank key of the last BIN warning popup shown in the session
        if(isset($data['binPopupShown'])){
            $data['custom_order_bin_popup_shown']= $data['binPopupShown'];
        }

        //Taiwan delivery type + convenience-store pickup (shipping-address-tw.php -> integrated.js addTwStorePickup)
        //  tw_delivery_type  HOME | 711 | FAMILY | HILIFE
        //  tw_store_id       text, leading zeros kept (e.g. 004114); empty for HOME, may be empty when typed
        //  tw_store_name     empty for HOME
        //  tw_store_address  empty for HOME
        //  tw_store_manual   empty for HOME, 0 = picked from the list, 1 = typed
        if(isset($data['tw_delivery_type'])){
            $twType = strtoupper(trim((string)$data['tw_delivery_type']));
            if(!in_array($twType, ['HOME', '711', 'FAMILY', 'HILIFE'], true)){
                $twType = 'HOME';
            }
            $twStore = ($twType !== 'HOME');
            $twText = function($key, $max) use ($data, $twStore){
                return $twStore ? mb_substr(trim((string)($data[$key] ?? '')), 0, $max) : '';
            };
            $data['custom_order_tw_delivery_type'] = $twType;
            $data['custom_order_tw_store_id']      = $twText('tw_store_id', 10);
            $data['custom_order_tw_store_name']    = $twText('tw_store_name', 100);
            $data['custom_order_tw_store_address'] = $twText('tw_store_address', 200);
            $data['custom_order_tw_store_manual']  = $twStore ? ((string)($data['tw_store_manual'] ?? '') === '1' ? '1' : '0') : '';
            unset($data['tw_delivery_type'], $data['tw_store_id'], $data['tw_store_name'], $data['tw_store_address'], $data['tw_store_manual']);
        }

        if(isset($_SESSION["custom_config"])){
            $data['custom_order_custom_config']= $_SESSION["custom_config"];
        }

        //sub9 is for everflow and sub9 is also use for dynamic headlines 
        if(isset($_SESSION["sub9"])){
            $data['custom_order_dynamic_headlines']= $_SESSION["sub9"];
        }

        //sub8is for everflow and sub8 is also use for holiday banner
        if(isset($_SESSION["sub8"])){
            $data['custom_order_holiday_banner']= $_SESSION["sub8"];
        }

        if(isset($data['custom1']) && $data['custom1']=="" && isset($_SESSION['direct_link_'.$this->campaignId])){
            $data['custom1']= $_SESSION['direct_link_'.$this->campaignId];
        } else if(!isset($data['custom1']) && isset($_SESSION['direct_link_'.$this->campaignId])){
            $data['custom1']= $_SESSION['direct_link_'.$this->campaignId];             
        }

        return $data;
    }

    private function importOrder($data){
        
        $turnstileCaptcha=$this->turnstileCaptcha($data);
        if($turnstileCaptcha !=""){
            http_response_code(200);
            echo json_encode([
                "result" => "ERROR",
                "message" => $this->deepLTranslate($turnstileCaptcha)
            ]);            
            exit;
        }

        if ($data["testmode"]=="true" || $data["testmode"]==true){
            $data["forceMerchantId"] = $this->stripeSandboxId;
        }

        $data["campaignId"] = $this->campaignId; 
        $data["paySource"] = "CREDITCARD";     

        //sessionId and orderId
        $data['sessionId'] = $_SESSION['session_id_'.$this->campaignId];
        if(isset($_SESSION['order_id_'.$this->campaignId])){
            $data['orderId']=$_SESSION['order_id_'.$this->campaignId];
        }

        $data['userAgent']=$_SERVER['HTTP_USER_AGENT'];
       
        //shippingInfo
        foreach ($data['shippingInfo'] as $key => $value){
            $data[$key]=$value;
        }

        //billing info
        foreach ($data['billingInfo'] as $key => $value){
            $data[$key]=$value;
        }

        // Cash on delivery (checkout-tw-cod*.php) ships to Taiwan only; the page already greys COD out for other countries
        if(strtoupper((string)($data['prepaidType'] ?? '')) === 'COD' && strtoupper((string)($data['shipCountry'] ?? '')) !== 'TW'){
            http_response_code(200);
            echo json_encode([
                "result" => "ERROR",
                "message" => $this->deepLTranslate("Cash on delivery is only available in Taiwan. Please choose card payment.")
            ]);
            exit;
        }

        $data=array_merge($data,$this->extractOrders($data['products'])); //orders
        $orderProducts = $data["products"];

        unset($data["billingInfo"]);
        unset($data["products"]);
        unset($data["shippingInfo"]);

        $data['custom_order_track_url']=$_SESSION['first_landpage_'.$this->campaignId]; //track url 
        $data['custom_order_language']=$this->targetLanguage; //send to api the selected language
        
        $data=$this->twCodAddress($data); //Taiwan COD (checkout-tw-cod.php): COC address fields + paySource COD
        $data=$this->customFields($data);
        $resp=$this->import_order($data);
        $resp_decode = json_decode($resp);
        $checkDup_order = $this->check_duplicate_order($resp_decode->message->customerId); //check previous
      
        if($resp_decode->result=="SUCCESS"){ 
            unset($_SESSION['order_data_'.$this->campaignId]); //clear order data first

            $_SESSION['order_data_'.$this->campaignId] =[
                "campaignId" => $this->campaignId,
                "emailAddress" => $resp_decode->message->emailAddress,
                "firstName" => $data['shipFirstName'],
                "lastName" => $data['shipLastName'],
                "mainProductQty" => $data['mainProductQty'],
                "mainProductId" => $data['mainProductId'],
                "mainProductPrice" => $data['mainProductPrice'],
                "orderId" => $resp_decode->message->orderId,
                "paySource" => $resp_decode->message->paySource,
                "orderProducts" => $orderProducts, 
                "items"=>  $resp_decode->message->items,
                "couponCode"=> $data['couponCode'],
                "shipProfileId"=> $data['shipProfileId'],
                "marketingOptIn"=> $data['marketingOptIn'],
                "forceMerchantId" =>  $data["forceMerchantId"]
            ];

            
            unset($_SESSION['token']); //clear token in every successful purchase     
            $resp_decode->message->nextPage = "/".$this->upsells[0]['page'].".php";
            $resp_decode->message->addOnTotal = $data['addOnTotal'];
            $resp_decode->message->testmode = $data['testmode'];
            $resp_decode->message->country_code = $_SESSION['sessionCountry'];
            $resp_decode->message->custom_config = $_SESSION['custom_config'];
            
            if(!isset($data['testmode'])){
                unset($resp_decode->message->testmode);
            }

            if(!isset($data['lang'])){
                unset($resp_decode->message->lang);
            } else if(isset($_SESSION['lang'])){
                $resp_decode->message->lang = $_SESSION['lang'];
            } else if($data['lang']!="") {
                $resp_decode->message->lang = $data['lang'];
            } else {
                $resp_decode->message->lang = $this->targetLanguage;
            }
             
        }

        if($resp_decode->result=="ERROR"){
            $this->messageCheck($resp_decode->message,$resp_decode->result);
        }else{
            $resp_decode=$this->logDuplicateOrder($checkDup_order,$resp_decode);//log duplicate
            echo json_encode([
                "result" => $resp_decode->result,
                "message" => $resp_decode->message
            ]);              
        }     
    }

    private function importOrderKlarna($data){

        if ($data["testmode"]=="true" || $data["testmode"]==true){
            $data["forceMerchantId"] = $this->stripeSandboxId;
        }else{
             $data["forceMerchantId"] = $this->stripeProductionId;
        }
       
        $data["campaignId"] = $this->campaignId; 
        $data["paySource"] = "PREPAID";
        $data['prepaidType'] = "KLARNA";
       
        //sessionId and orderId
        $data['sessionId'] = $_SESSION['session_id_'.$this->campaignId];
        if(isset($_SESSION['order_id_'.$this->campaignId])){
            $data['orderId']=$_SESSION['order_id_'.$this->campaignId];
        }

        $data['userAgent']=$_SERVER['HTTP_USER_AGENT'];
        
       
        //billing info
        foreach ($data['billingInfo'] as $key => $value){
            $data[$key]=$value;
        }

        
        $data=array_merge($data,$this->extractOrders($data['products'])); //orders  

        $orderProducts = $data["products"];
        $data['shipAddress1']=$data['address1'];
        $data['shipPostalCode']=$data['postalCode'];
        $data['shipCity']=$data['city'];
        $data['shipCountry']=$data['country'];
        $data['shipState']=$data['state'];

        unset($data["billingInfo"]);
        unset($data["products"]);

        $data['custom_order_track_url']=$_SESSION['first_landpage_'.$this->campaignId]; //track url 
        $data['custom_order_language']=$this->targetLanguage; //send to api the selected language

        $data=$this->customFields($data);
        $resp=$this->import_order($data);
        $resp_decode = json_decode($resp);
        $checkDup_order = $this->check_duplicate_order($resp_decode->message->customerId); //check previous

        if($resp_decode->result=="ERROR"){
            $this->messageCheck($resp_decode->message,$resp_decode->result);
        }else{
            $resp_decode=$this->logDuplicateOrder($checkDup_order,$resp_decode); //logDuplicate
            echo json_encode([
                "result" => $resp_decode->result,
                "message" => $resp_decode->message
            ]);              
        }          
    }

    private function importOrderPrepaid($data){

        if ($data["testmode"]=="true" || $data["testmode"]==true){
            $data["forceMerchantId"] = $this->stripeSandboxId;
        }else{
             $data["forceMerchantId"] = $this->stripeProductionId;
        }
       
        $data["campaignId"] = $this->campaignId; 
        $data["paySource"] = "PREPAID";
       
        //sessionId and orderId
        $data['sessionId'] = $_SESSION['session_id_'.$this->campaignId];
        if(isset($_SESSION['order_id_'.$this->campaignId])){
            $data['orderId']=$_SESSION['order_id_'.$this->campaignId];
        }

        $data['userAgent']=$_SERVER['HTTP_USER_AGENT'];        
       
         //shippingInfo
        foreach ($data['shippingInfo'] as $key => $value){
            $data[$key]=$value;
        }

        //billing info
        foreach ($data['billingInfo'] as $key => $value){
            $data[$key]=$value;
        }
        
        
        $data=array_merge($data,$this->extractOrders($data['products'])); //orders          

        unset($data["billingInfo"]);
        unset($data["products"]);
        unset($data["shippingInfo"]);

        $data['custom_order_track_url']=$_SESSION['first_landpage_'.$this->campaignId]; //track url
        $data['custom_order_language']=$this->targetLanguage; //send to api the selected language

        
        $data=$this->customFields($data);
        $resp=$this->import_order($data);
        $resp_decode = json_decode($resp);
        $checkDup_order = $this->check_duplicate_order($resp_decode->message->customerId); //check previous

        if($resp_decode->result=="ERROR"){
            $this->messageCheck($resp_decode->message,$resp_decode->result);
        }else{
            $resp_decode=$this->logDuplicateOrder($checkDup_order,$resp_decode); //logDuplicate
            echo json_encode([
                "result" => $resp_decode->result,
                "message" => $resp_decode->message
            ]);              
        }          
    }

    private function importUpsell($data){
        
        $data["paySource"] =  $_SESSION['order_data_'.$this->campaignId]['paySource'];        
        if($_SESSION['order_data_'.$this->campaignId]['paySource']==="PAYPAL"){
            $data["forceMerchantId"] = $_SESSION['order_data_'.$this->campaignId]["paypalBillerId"];
        }else if($_SESSION['order_data_'.$this->campaignId]["forceMerchantId"]!==null){
            $data["forceMerchantId"] = $_SESSION['order_data_'.$this->campaignId]["forceMerchantId"];
        } else if ($data["testmode"]=="true" || $data["testmode"]==true){
            $data["forceMerchantId"] = $this->stripeSandboxId;
        } 
               
        $data['sessionId'] = $_SESSION['session_id_'.$this->campaignId];
        $data["orderId"] =  $_SESSION['order_data_'.$this->campaignId]['orderId'];

        $data=array_merge($data,$this->extractOrders($data['products'])); //orders  
        $orderProducts = $data["products"];
        unset($data["products"]);

        $resp=$this->import_upsale($data);
        $resp_decode = json_decode($resp);
        
        if($resp_decode->result=="SUCCESS"){ 
            unset($_SESSION['order_data_upsell'.$this->campaignId]); //clear order data first

            $_SESSION['order_data_'.$this->campaignId]["items"]= $resp_decode->message->items;

            // Track cumulative qty across accepted upsells
            $upsellQty = intval($data['product1_qty'] ?? 0);
            $prevQty = $_SESSION['order_data_'.$this->campaignId]['accumulatedQty'] 
                    ?? $_SESSION['order_data_'.$this->campaignId]['mainProductQty'];
            $_SESSION['order_data_'.$this->campaignId]['accumulatedQty'] = intval($prevQty) + $upsellQty;


            $_SESSION['order_data_upsell'.$this->campaignId] =[
                "orderProducts" => $orderProducts
            ];

            unset($_SESSION['token']); //clear token in every successful purchase
            $resp_decode->message->nextPage = "/".$this->nextFunnelPage($data['page'])['yesBtnTo'].".php";
            $resp_decode->message->testmode = $data['testmode'];
            $resp_decode->message->country_code = $_SESSION['sessionCountry'];
            $resp_decode->message->custom_config = $_SESSION['custom_config'];
            // card (non-3DS) + PayPal reference-transaction upsells: when the no-thanks popup
            // downsell was accepted, tell the client to fire the downsell Everflow event.
            $dsEfEventId = $this->resolveDownsellEverflowEventId($data['page']);
            if ($dsEfEventId !== null) {
                $resp_decode->message->everflowEventId = $dsEfEventId;
            }
            if(!isset($data['testmode'])){
                unset($resp_decode->message->testmode);
            }

            if(!isset($data['lang'])){
                unset($resp_decode->message->lang);
            } else if(isset($_SESSION['lang'])){
                $resp_decode->message->lang = $_SESSION['lang'];
            } else if($data['lang']!="") {
                $resp_decode->message->lang = $data['lang'];
            } else {
                $resp_decode->message->lang = $this->targetLanguage;
            }
        }else if($resp_decode->result=="MERC_REDIRECT" && $data["paySource"] ==="PAYPAL"){
             echo json_encode([
                "result" => "ERROR",
                "message" => $this->deepLTranslate("Reference Transaction was disabled in the gateway.")
            ]); 
            return;        
        }

        if($resp_decode->result=="ERROR"){
            $this->messageCheck($resp_decode->message,$resp_decode->result);
        }else{
            echo json_encode([
                "result" => $resp_decode->result,
                "message" => $resp_decode->message
            ]);              
        } 

    }

    private function noUpsellClick($data){ 
        $lang=null;
        if(isset($_SESSION['lang'])){
            $lang = $_SESSION['lang'];
        } else if($data['lang']!="") {
            $lang = $data['lang'];
        } else {
            $lang = $this->targetLanguage;
        }   
       
        echo json_encode([
                "result" => "SUCCESS",                
                "message"=>[
                    "orderId" => $_SESSION['order_data_'.$this->campaignId]['orderId'],
                    "nextPage" => "/".$this->nextFunnelPage($data['page'])['noBtnTo'].".php",
                    "paypalUrl"=> null,
                    "country_code"=> $_SESSION['sessionCountry'],
                    "lang" => $lang
                ]
        ]);
    }

    public function confirmOrder($data){              
        $resp=$this->confirm_order($data["orderId"]);
        $resp_decode = json_decode($resp);
        echo json_encode([
                "result" => $resp_decode->result,
                "message" => $resp_decode->message
        ]); 
    }

    private function to_cents($amount, $currency): int {
         $zeroDecimalCurrencies = [
            'BIF','CLP','DJF','GNF','JPY','KMF',
            'KRW','MGA','PYG','RWF','UGX',
            'VND','VUV','XAF','XOF','XPF'
        ];

        $currency = strtoupper($currency);

        if (in_array($currency, $zeroDecimalCurrencies, true)) {
            return (int) round($amount);
        }

        return (int) round($amount * 100);        
    }

    private function queryCustomerRec($fname, $lname, $email, $numDays){
         $foundOrders=0;
         $checkCustomer = $this->queryCustomerRecord($fname, $lname, $email, $numDays);
         if($checkCustomer != null){
                       $customerRecord= json_decode($checkCustomer); 
                       $checkExistingorder = $this->check_duplicate_order($customerRecord->customerId, $numDays); //check previous
                       
                       if($checkExistingorder != null){
                            $existingOrderFound= json_decode($checkExistingorder);  
                            $foundOrders=$existingOrderFound->foundOrders;
                       }

         }
        return $foundOrders;
    }

    private function checkEmptyValues($shipField, $billingField){
        if($shipField == "" || $shipField == "."){
            if($billingField == "" || $billingField == "."){
                return ".";
            }else{
                return $billingField;
            }
        }else{
            return $shipField;
        }
    }

    private function stripeExpressOrderImport($data){
            
            $secretKey = $this->stripeKeys['live_secretKey'];
            if ($data["testmode"]=="true" || $data["testmode"]==true){
                $secretKey=$this->stripeKeys['sandbox_secretKey'];
            }

            if($data['paymentType'] == "google_pay" ){
                $data['paySource']= 'GOOGLEPAY';
            }else if($data['paymentType'] == "apple_pay" ){
                $data['paySource']= 'APPLEPAY';
            }else if($data['paymentType'] == "link" ){
                $data['paySource']= 'LINK';
            }else{
                echo json_encode([
                        "result" => "ERROR",
                        "message" => "Invalid Payment Type"
                ]);
                exit;
            }

            //shippingInfo
            foreach ($data['shippingInfo'] as $key => $value){
                $data[$key]=$value;
            }

            //billing info
            foreach ($data['billingInfo'] as $key => $value){
                $data[$key]=$value;
            }   

            $data=$this->customFields($data);
            
            // Ensure Stripe SDK loaded
            if (!class_exists(\Stripe\Stripe::class)) {
                echo json_encode(["result"=>"ERROR","message"=>$this->deepLTranslate("Stripe SDK not loaded. Did you run composer require stripe/stripe-php?")]);
                return;
            }

            if($this->queryCustomerRec($data['firstName'], $data['lastName'], $data['emailAddress'], (int)$this->reOrderDays - 1) > 0){
                echo json_encode(["result"=>"ERROR","message"=>$this->deepLTranslate("You have already purchased from this campaign.")]);
                return;        
            }

            // ---------------------------------------------------------------------
            // STEP 1: Import the order into Checkout Champ FIRST.
            // If the CRM import fails, stop here and do NOT charge the customer in Stripe.
            // ---------------------------------------------------------------------
            $data["campaignId"] = $this->campaignId;
            $data['userAgent']=$_SERVER['HTTP_USER_AGENT'];
            // skipQA is intentionally not set: the order waits in QA until the Stripe charge
            // result is known, then it is APPROVED (charged) or DECLINED (charge failed).
            $data=array_merge($data,$this->extractOrders($data['products'])); //orders
            $orderProducts = $data["products"];
            $data['address1']= $this->checkEmptyValues(trim($data['address1']), trim($data['shipAddress1']));
            $data['address2']= $this->checkEmptyValues(trim($data['address2']), trim($data['shipAddress2']));
            $data['city']=  $this->checkEmptyValues(trim($data['city']), trim($data['shipCity']));
            $data['state']= $this->checkEmptyValues(trim($data['state']), trim($data['shipState']));
            $data['postalCode']=  $this->checkEmptyValues(trim($data['postalCode']),trim($data['shipPostalCode']));
            $data['country']= $this->checkEmptyValues(trim($data['country']), trim($data['shipCountry']));

            $data['shipAddress1']= $this->checkEmptyValues(trim($data['shipAddress1']), trim($data['address1']));
            $data['shipAddress2']= $this->checkEmptyValues(trim($data['shipAddress2']), trim($data['address2']));
            $data['shipCity']=  $this->checkEmptyValues(trim($data['shipCity']), trim($data['city']));
            $data['shipState']= $this->checkEmptyValues(trim($data['shipState']), trim($data['state']));
            $data['shipPostalCode']=  $this->checkEmptyValues(trim($data['shipPostalCode']),trim($data['postalCode']));
            $data['shipCountry']= $this->checkEmptyValues(trim($data['shipCountry']), trim($data['country']));

            $data['shipFirstName']= $this->checkEmptyValues(((preg_match('/\d/', $data['shipFirstName']))? trim($data['firstName']) : trim($data['shipFirstName'])), trim($data['firstName']));
            $data['shipLastName']= $this->checkEmptyValues(((preg_match('/\d/', $data['shipLastName']))? trim($data['lastName']) : trim($data['shipLastName'])), trim($data['lastName']));

            $data['custom_order_track_url']=$_SESSION['first_landpage_'.$this->campaignId]; //track url
            $data['custom_order_language']=$this->targetLanguage; //send to api the selected language

            //SessionId
            $data['sessionId'] = $_SESSION['session_id_'.$this->campaignId];

            unset($data["billingInfo"]);
            unset($data["products"]);
            unset($data["shippingInfo"]);

            // Checkout Champ has no Link pay source; import it as PREPAID
            // while the session keeps LINK for the upsell pages
            $importData = $data;
            if($data['paySource'] == 'LINK'){
                $importData['paySource'] = 'PREPAID';
            }
            $resp=$this->import_order($importData);
            $resp_decode = json_decode($resp);

            if(!isset($resp_decode->result) || $resp_decode->result != "SUCCESS" || empty($resp_decode->message->orderId)){
                // CRM import failed: the customer is NOT charged in Stripe
                $this->messageCheck($resp_decode->message ?? "Unable to create order. Please try again.", "ERROR");
                return;
            }

            $cocOrderId = $resp_decode->message->orderId;
            $cocCustomerId = $resp_decode->message->customerId;
            $checkDup_order = $this->check_duplicate_order($cocCustomerId); //check previous

            // ---------------------------------------------------------------------
            // STEP 2: Charge the customer in Stripe.
            // Any failure from here on marks the Checkout Champ order as DECLINED.
            // ---------------------------------------------------------------------
            \Stripe\Stripe::setApiKey($secretKey);

            try {

                    $customer = \Stripe\Customer::create([
                        'email' => $data['emailAddress'],
                        'name'  => $data['shippingName'],
                        'phone' => $data['phoneNumber'],
                        'address' => [
                            'line1'       => $data['address1'],
                            'line2'       => $data['address2'],
                            'city'        => $data['city'],
                            'state'       => $data['state'],
                            'postal_code' => $data['postalCode'],
                            'country'     => $data['country']
                        ],
                        'shipping' => [
                            'name' => $data['shippingName'],
                            'phone' => $data['phoneNumber'],
                            'address' => [
                                'line1'       => $data['shipAddress1'],
                                'line2'       => $data['shipAddress2'],
                                'city'        => $data['shipCity'],
                                'state'       => $data['shipState'],
                                'postal_code' => $data['shipPostalCode'],
                                'country'     => $data['shipCountry']
                            ]
                        ]
                    ]);

                    $intentParams = [
                            'amount' => $this->to_cents($data['amount'], $data['currency']), // $49.99
                            'currency' => $data['currency'],
                            //'confirmation_token' => $data['confirmationTokenId'],
                            'payment_method' => $data['paymentMethodId'],
                            'return_url' => $data['return_url'],
                            'setup_future_usage' => 'off_session',
                            'confirmation_method' => 'automatic',
                            'description' => 'Main Product Order',
                            'confirm' => true,
                            'customer' =>  $customer->id,
                            'metadata' => [
                                'campaignId'   => (string)$this->campaignId,
                                'orderId'      => (string)$cocOrderId, // Checkout Champ order id
                                'cocCustomerId'=> (string)$cocCustomerId, // Checkout Champ customer id (webhook notes)
                                'paySource'    => $data['paySource'],
                                'customerName' => trim($data['shipFirstName'].' '.$data['shipLastName']),
                                'emailAddress' => $data['emailAddress'],
                                'phoneNumber'  => $data['phoneNumber']
                            ]
                    ];
                    if($data['paySource'] == 'LINK'){
                        // Link needs a customer mandate to save the payment method for the upsell charges
                        $intentParams['mandate_data'] = [
                            'customer_acceptance' => [
                                'type' => 'online',
                                'online' => [
                                    'ip_address' => $this->getClientIp(),
                                    'user_agent' => $_SERVER['HTTP_USER_AGENT']
                                ]
                            ]
                        ];
                    }
                    $paymentIntent = \Stripe\PaymentIntent::create($intentParams);

                    // succeeded -> approve, processing -> pending (stays in QA), anything else -> decline
                    $paymentResult = $this->stripeExpressResolvePaymentIntent($paymentIntent);
                    if ($paymentResult['action'] === 'decline') {
                            $this->stripeExpressDeclineOrder($cocOrderId, $cocCustomerId, $data['paySource'], $paymentResult['reason'], $paymentIntent->id, $customer->id);
                            return;
                    }

            } catch (\Stripe\Exception\CardException $e) {
                    // Stripe throws on a declined Apple Pay / Google Pay / Link charge when confirm=true
                    $declinedIntent = $e->getError()->payment_intent ?? null;
                    $this->stripeExpressDeclineOrder(
                        $cocOrderId,
                        $cocCustomerId,
                        $data['paySource'],
                        $e->getMessage().($e->getDeclineCode() ? " (".$e->getDeclineCode().")" : ""),
                        $declinedIntent->id ?? "",
                        isset($customer) ? $customer->id : ""
                    );
                    return;
            } catch (Exception $e) {
                    // Any other Stripe failure (API error, invalid request, network...) also declines the CRM order
                    $this->stripeExpressDeclineOrder(
                        $cocOrderId,
                        $cocCustomerId,
                        $data['paySource'],
                        $e->getMessage(),
                        isset($paymentIntent) ? $paymentIntent->id : "",
                        isset($customer) ? $customer->id : ""
                    );
                    return;
            }

            // ---------------------------------------------------------------------
            // STEP 3: Stripe charge succeeded, approve the Checkout Champ order.
            // A processing (asynchronous) payment is not approved yet: the order stays in QA.
            // ---------------------------------------------------------------------
            if ($paymentResult['action'] === 'pending') {
                $this->stripeExpressPendingOrder("order_pending", $cocOrderId, $cocCustomerId, $data['paySource'], $paymentResult['reason'], $importData, $paymentIntent, $customer->id);
            } else {
                $approveResp = $this->order_qa([
                    'orderId' => $cocOrderId,
                    'action'  => 'APPROVE'
                ]);
                $approveDecode = json_decode($approveResp);
                if(!isset($approveDecode->result) || $approveDecode->result != "SUCCESS"){
                    // Customer is charged in Stripe but the CRM order is still stuck in QA.
                    // Log it to the Stripe Wallets Logs for manual approval; the checkout itself continues
                    // because the payment and the CRM order both exist.
                    error_log("stripeExpressOrderImport: order_qa APPROVE failed for order ".$cocOrderId.
                              ", PaymentIntent ".$paymentIntent->id.": ".($approveResp ?: "empty response"));
                    $this->logWalletImportError(
                        "order_approve",
                        array_merge($importData, ['orderId' => $cocOrderId]),
                        $approveResp ?: json_encode(["result" => "ERROR", "message" => "Empty response from order/qa APPROVE"]),
                        $paymentIntent,
                        $customer->id
                    );
                }
            }

            unset($_SESSION['order_data_'.$this->campaignId]); //clear order data first

            //add note to customer
            $this->customer_add_note(
                array(
                    "customerId" => $cocCustomerId,
                    "message" => $cocOrderId." created using Stripe Express Checkout. Generated Stripe Customer id: ".$customer->id.
                                                                ", Payment Type: ".$data["paySource"].
                                                                ", Payment Intent Id: ". $paymentIntent->id
                )
            );

            $_SESSION['order_data_'.$this->campaignId] =[
                "campaignId" => $this->campaignId,
                "emailAddress" => $resp_decode->message->emailAddress,
                "firstName" => $resp_decode->message->firstName,
                "lastName" => $resp_decode->message->lastName,
                "walletCustomerId" => $customer->id, //stripe customer id
                "walletPaymentIntentId" => $paymentIntent->id, //stripe payment id
                "walletPaymentMethodId" => $data['paymentMethodId'], //stripe confirmation token
                "mainProductQty" => $data['mainProductQty'],
                "mainProductId" => $data['mainProductId'],
                "mainProductPrice" => $data['mainProductPrice'],
                "orderId" => $cocOrderId,
                "customerId" => $cocCustomerId, //used to note upsell declines
                "paySource" => $data['paySource'],
                "orderProducts" => $orderProducts,
                "items"=>  $resp_decode->message->items,
                "couponCode"=> $data['couponCode'],
                "shipProfileId"=> $data['shipProfileId'],
                "marketingOptIn"=> $data['marketingOptIn']
            ];

            unset($_SESSION['token']); //clear token in every successful purchase
            $resp_decode->message->nextPage = "/".$this->upsells[0]['page'].".php";
            $resp_decode->message->addOnTotal = $data['addOnTotal'];
            $resp_decode->message->testmode = $data['testmode'];
            $resp_decode->message->country_code = $_SESSION['sessionCountry'];
            $resp_decode->message->custom_config = $_SESSION['custom_config'];

            if(!isset($data['testmode'])){
                unset($resp_decode->message->testmode);
            }

            if(!isset($data['lang'])){
                unset($resp_decode->message->lang);
            } else if(isset($_SESSION['lang'])){
                $resp_decode->message->lang = $_SESSION['lang'];
            } else if($data['lang']!="") {
                $resp_decode->message->lang = $data['lang'];
            }else{
                $resp_decode->message->lang = $this->targetLanguage;
            }

            $resp_decode=$this->logDuplicateOrder($checkDup_order,$resp_decode);//log duplicate
            echo json_encode([
                "result" => $resp_decode->result,
                "message" => $resp_decode->message
            ]);
    }

    // Mark an already imported Stripe Express (Apple Pay / Google Pay / Link) Checkout Champ order
    // as DECLINED when the Stripe charge failed, and record the reason as a customer note
    private function stripeExpressDeclineOrder($orderId, $customerId, $paySource, $declineReason, $paymentIntentId, $stripeCustomerId){

            // Order QA Decline
            $this->order_qa([
                'orderId'  => $orderId,
                'action'   => 'DECLINE'
            ]);

            $this->customer_add_note([
                "customerId" => $customerId,
                "message" => $orderId." declined using Stripe Express Checkout. Stripe Customer id: ".$stripeCustomerId.
                            ", Payment Type: ".$paySource.
                            ", Payment Intent Id: ".$paymentIntentId.
                            ", Reason: ".$declineReason
            ]);

            echo json_encode([
                        "result" => "ERROR",
                        "message" => $this->deepLTranslate("Transaction Declined"),
                        "decline" => true
            ]);
    }

    private function stripeExpressUpsellImport($data){

            // Guard against duplicate Stripe charges: if this upsell's product(s) are already
            // part of the order (e.g. double-submit, back-button resubmit, or a retried request),
            // reject here instead of charging Stripe again and letting Checkout Champ report
            // "already taken" after the money has already moved.
            $existingItems = $_SESSION['order_data_'.$this->campaignId]['items'] ?? [];
            $requestedProductIds = array_column($data['products'] ?? [], 'productId');
            foreach ($existingItems as $item) {
                if (isset($item->productId) && in_array($item->productId, $requestedProductIds)) {
                    echo json_encode([
                        "result" => "ERROR",
                        "message" => $this->deepLTranslate("This upsale was already taken.")
                    ]);
                    return;
                }
            }

            $secretKey = $this->stripeKeys['live_secretKey'];
            if ($data["testmode"]=="true" || $data["testmode"]==true){
                $secretKey=$this->stripeKeys['sandbox_secretKey'];
            }

            // if($data['paymentType'] == "google_pay" ){
            //     $data['paySource']= 'GOOGLEPAY';
            // }else if($data['paymentType'] == "apple_pay" ){
            //     $data['paySource']= 'APPLEPAY';
            // }else{
            //     echo json_encode([
            //             "result" => "ERROR",
            //             "message" => "Invalid Payment Type"
            //     ]);
            //     exit;
            // }

            //shippingInfo
            // foreach ($data['shippingInfo'] as $key => $value){
            //     $data[$key]=$value;
            // }

            //billing info
            // foreach ($data['billingInfo'] as $key => $value){
            //     $data[$key]=$value;
            // }  
            
            // Ensure Stripe SDK loaded
            if (!class_exists(\Stripe\Stripe::class)) {
                echo json_encode(["result"=>"ERROR","message"=>$this->deepLTranslate("Stripe SDK not loaded. Did you run composer require stripe/stripe-php?")]);
                return;
            }

            $orderData = $_SESSION['order_data_'.$this->campaignId] ?? [];
            if (empty($orderData['orderId']) || empty($orderData['walletCustomerId']) || empty($orderData['walletPaymentMethodId'])) {
                echo json_encode([
                    "result" => "ERROR",
                    "message" => $this->deepLTranslate("Your session has expired. Please reload the page.")
                ]);
                return;
            }

            // Checkout Champ upsale payload, built now but only sent AFTER Stripe has charged the customer
            $data["campaignId"] = $this->campaignId;
            $data['orderId'] = $orderData['orderId'];
            $data = array_merge($data, $this->extractOrders($data['products'])); //orders
            $orderProducts = $data["products"];
            unset($data["products"]);
            $declineData = array_merge($data, ["products" => $orderProducts]); // decline note lists the upsell products

            // Copy of the upsale payload stored on the PaymentIntent (metadata cocUpsale), so stripe-webhook.php
            // can import the upsell itself if the payment is still processing at checkout and succeeds later.
            // Stripe metadata values are limited to 500 characters.
            $cocUpsale = ['campaignId' => $this->campaignId, 'orderId' => $orderData['orderId']];
            foreach ($data as $key => $value) {
                if (preg_match('/^(product|variant)\d+_/', $key)) {
                    $cocUpsale[$key] = $value;
                }
            }
            $cocUpsaleJson = json_encode($cocUpsale);
            if (strlen($cocUpsaleJson) > 500) {
                error_log("stripeExpressUpsellImport: upsale payload too long for Stripe metadata (".strlen($cocUpsaleJson)." chars), webhook import unavailable for order ".$orderData['orderId']);
                $cocUpsaleJson = '';
            }

            // ---------------------------------------------------------------------
            // STEP 1: CHARGE the customer in Stripe FIRST.
            // Only a charge that SUCCEEDED is imported into Checkout Champ. A declined / canceled /
            // failed / still processing payment is NOT imported (declines are only recorded as a customer note).
            // ---------------------------------------------------------------------
            \Stripe\Stripe::setApiKey($secretKey);
            // Retry network failures automatically; the SDK sends an idempotency key with each retry,
            // so a lost response can never create a second charge
            \Stripe\Stripe::setMaxNetworkRetries(2);

            try {
                    $paymentIntent = \Stripe\PaymentIntent::create([
                        'amount' => $this->to_cents($data['amount'], $data['currency']), // $49.99
                        'currency' => $data['currency'],
                        'payment_method' => $orderData['walletPaymentMethodId'],
                        'return_url' => $data['returnurl'],
                        'setup_future_usage' => 'off_session',
                        'confirmation_method' => 'automatic',
                        'description' => 'Upsell Product Order',
                        'customer' => $orderData['walletCustomerId'],
                        'confirm' => true,
                        'metadata' => [
                            'campaignId'    => (string)$this->campaignId,
                            'mainOrderId'   => (string)$orderData['orderId'],
                            'cocCustomerId' => (string)($orderData['customerId'] ?? ''), // Checkout Champ customer id (webhook notes)
                            'paySource'     => (string)($orderData['paySource'] ?? ''),
                            'page'          => (string)($data['page'] ?? ''),
                            'productIds'    => implode(',', $requestedProductIds),
                            'cocUpsale'     => $cocUpsaleJson // upsale payload for the webhook (pending payments only)
                        ]
                    ]);

                    // succeeded -> approve, processing -> pending, anything else (declined / canceled) -> decline
                    $paymentResult = $this->stripeExpressResolvePaymentIntent($paymentIntent);
                    if ($paymentResult['action'] === 'decline') {
                            $this->stripeExpressUpsellDeclineImport($declineData, $paymentResult['reason'], $paymentIntent->id);
                            return;
                    }

            } catch (\Stripe\Exception\CardException $e) {
                    // Stripe throws on a declined Apple Pay / Google Pay / Link charge when confirm=true
                    $declinedIntent = $e->getError()->payment_intent ?? null;
                    $this->stripeExpressUpsellDeclineImport(
                        $declineData,
                        $e->getMessage().($e->getDeclineCode() ? " (".$e->getDeclineCode().")" : ""),
                        $declinedIntent->id ?? ""
                    );
                    return;
            } catch (\Exception $e) {
                    // Any other Stripe failure (API error, invalid request, network...): not imported either
                    $this->stripeExpressUpsellDeclineImport(
                        $declineData,
                        $e->getMessage(),
                        isset($paymentIntent) ? $paymentIntent->id : ""
                    );
                    return;
            }

            $logData = array_merge($data, ['paySource' => $orderData['paySource'] ?? null]);

            if ($paymentResult['action'] === 'pending') {
                // Payment still processing: NOT charged yet, so it is NOT imported into Checkout Champ now.
                // The PaymentIntent is flagged cocImportPending=1: stripe-webhook.php imports + APPROVES the upsell
                // on payment_intent.succeeded, and imports nothing on payment_intent.payment_failed / canceled.
                $webhookImport = ($cocUpsaleJson !== '');
                if ($webhookImport) {
                    try {
                        \Stripe\PaymentIntent::update($paymentIntent->id, ['metadata' => ['cocImportPending' => '1']]);
                    } catch (\Exception $e) {
                        // the webhook also flags it on payment_intent.processing (backup)
                        error_log("stripeExpressUpsellImport: failed to flag PaymentIntent ".$paymentIntent->id." cocImportPending=1: ".$e->getMessage());
                    }
                }
                $pendingAction = $webhookImport
                    ? "The Stripe webhook imports and approves the upsell automatically once the payment succeeds, nothing is imported if it fails."
                    : "Import the upsell manually once the Stripe payment succeeds, do nothing if it fails.";

                error_log("stripeExpressUpsellImport: PaymentIntent ".$paymentIntent->id." is processing for order ".$orderData['orderId'].
                          ", upsell not imported yet. ".$pendingAction);
                $this->logWalletImportError(
                    "upsell_pending",
                    $logData,
                    json_encode(["result" => "PENDING", "message" => $paymentResult['reason'].". Not imported into Checkout Champ yet. ".$pendingAction]),
                    $paymentIntent,
                    $orderData['walletCustomerId']
                );
                if (!empty($orderData['customerId'])) {
                    $this->customer_add_note([
                        "customerId" => $orderData['customerId'],
                        "message" => "Upsell payment PROCESSING in Stripe for order: ".$orderData['orderId'].", not imported yet. ".$pendingAction." Stripe Customer id: ".$orderData['walletCustomerId'].
                                    ", Payment Type: ".$orderData['paySource'].
                                    ", Payment Intent Id: ".$paymentIntent->id.
                                    ", Products: ".implode(", ", $requestedProductIds).
                                    ", Amount: ".$data['amount']." ".$data['currency']
                    ]);
                }
                $this->stripeExpressUpsellMarkTaken($requestedProductIds);
                $resp_decode = (object)["result" => "SUCCESS", "message" => (object)["orderId" => $orderData['orderId']]];
            } else {
                // ---------------------------------------------------------------------
                // STEP 2: Stripe charge SUCCEEDED, import the upsell into Checkout Champ (into QA, skipQA = 0)
                // and APPROVE it. The import is retried; if it still fails the charge is REFUNDED,
                // so the customer is never charged for an upsell that is not in Checkout Champ.
                // ---------------------------------------------------------------------
                $data['skipQA'] = 0;
                $data['externalOrderId'] = $paymentIntent->id;

                $maxAttempts = 3;
                $importOk = false;
                for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
                    $resp = $this->import_upsale($data);
                    $resp_decode = json_decode($resp);
                    if (isset($resp_decode->result) && $resp_decode->result == "SUCCESS" && !empty($resp_decode->message->orderId)) {
                        $importOk = true;
                        break;
                    }
                    error_log("stripeExpressUpsellImport: upsale/import attempt ".$attempt."/".$maxAttempts." failed for order ".$orderData['orderId'].
                              ", PaymentIntent ".$paymentIntent->id.": ".($resp ?: "empty response"));
                    if ($attempt < $maxAttempts) {
                        sleep($attempt);
                    }
                }

                if (!$importOk) {
                    $released = $this->stripeExpressReleasePayment($paymentIntent); // refund

                    if ($released !== null) {
                        error_log("stripeExpressUpsellImport: upsale/import failed for order ".$orderData['orderId'].
                                  ", PaymentIntent ".$paymentIntent->id." ".$released);
                        if (!empty($orderData['customerId'])) {
                            $this->customer_add_note([
                                "customerId" => $orderData['customerId'],
                                "message" => "Upsell NOT completed for order: ".$orderData['orderId'].", Checkout Champ import failed, Stripe payment ".$released.". ".
                                            "If this upsell still shows in Checkout Champ, decline it in QA. Stripe Customer id: ".$orderData['walletCustomerId'].
                                            ", Payment Type: ".$orderData['paySource'].
                                            ", Payment Intent Id: ".$paymentIntent->id.
                                            ", Products: ".implode(", ", $requestedProductIds).
                                            ", Amount: ".$data['amount']." ".$data['currency'].
                                            ", Checkout Champ: ".json_encode($resp_decode->message ?? $resp)
                            ]);
                        }
                        $this->messageCheck($resp_decode->message ?? "Unable to process your order. Please try again.", "ERROR");
                        return;
                    }

                    // Last resort, the refund failed: log it for manual follow up and keep the funnel going
                    $this->logWalletImportError(
                        "upsell",
                        $logData,
                        $resp ?: json_encode(["result" => "ERROR", "message" => "Empty response from upsale/import"]),
                        $paymentIntent,
                        $orderData['walletCustomerId']
                    );
                    if (!empty($orderData['customerId'])) {
                        $this->customer_add_note([
                            "customerId" => $orderData['customerId'],
                            "message" => "Upsell CHARGED in Stripe, Checkout Champ import AND automatic refund failed for order: ".$orderData['orderId'].", import or refund it manually. Stripe Customer id: ".$orderData['walletCustomerId'].
                                        ", Payment Type: ".$orderData['paySource'].
                                        ", Payment Intent Id: ".$paymentIntent->id.
                                        ", Products: ".implode(", ", $requestedProductIds).
                                        ", Amount: ".$data['amount']." ".$data['currency']
                        ]);
                    }
                    $this->stripeExpressUpsellMarkTaken($requestedProductIds);
                    $resp_decode = (object)["result" => "SUCCESS", "message" => (object)["orderId" => $orderData['orderId']]];
                } else {
                    $upsellOrderId = $resp_decode->message->orderId;
                    $upsellCustomerId = $resp_decode->message->customerId ?? $orderData['customerId'];

                    // Charged in Stripe and imported into Checkout Champ: approve the upsell in QA
                    $approveResp = $this->order_qa([
                        'orderId' => $upsellOrderId,
                        'action'  => 'APPROVE'
                    ]);
                    $approveDecode = json_decode($approveResp);
                    if (!isset($approveDecode->result) || $approveDecode->result != "SUCCESS") {
                        // Customer is charged in Stripe but the CRM upsell is still stuck in QA.
                        // Log it for manual approval; the funnel continues because the payment and the CRM upsell both exist.
                        error_log("stripeExpressUpsellImport: order_qa APPROVE failed for upsell order ".$upsellOrderId.
                                  ", PaymentIntent ".$paymentIntent->id.": ".($approveResp ?: "empty response"));
                        $this->logWalletImportError(
                            "upsell_approve",
                            array_merge($logData, ['orderId' => $upsellOrderId]),
                            $approveResp ?: json_encode(["result" => "ERROR", "message" => "Empty response from order/qa APPROVE"]),
                            $paymentIntent,
                            $orderData['walletCustomerId']
                        );
                    }

                    //add note to customer
                    $this->customer_add_note(
                        array(
                            "customerId" => $upsellCustomerId,
                            "message" => "Upsell order: ".$upsellOrderId." created using Stripe Express Checkout. Stripe Customer id: ".$orderData['walletCustomerId'].
                                                                        ", Payment Type: ".$orderData["paySource"].
                                                                        ", Payment Intent Id: ". $paymentIntent->id
                        )
                    );

                    $_SESSION['order_data_'.$this->campaignId]["items"]= $resp_decode->message->items;
                }
            }

            unset($_SESSION['order_data_upsell'.$this->campaignId]); //clear order data first

            // Track cumulative qty across accepted upsells
            $upsellQty = intval($data['product1_qty'] ?? 0);
            $prevQty = $_SESSION['order_data_'.$this->campaignId]['accumulatedQty']
                    ?? $_SESSION['order_data_'.$this->campaignId]['mainProductQty'];
            $_SESSION['order_data_'.$this->campaignId]['accumulatedQty'] = intval($prevQty) + $upsellQty;

            $_SESSION['order_data_upsell'.$this->campaignId] =[
                "orderProducts" => $orderProducts
            ];

            unset($_SESSION['token']); //clear token in every successful purchase
            $resp_decode->message->nextPage = "/".$this->nextFunnelPage($data['page'])['yesBtnTo'].".php";
            $resp_decode->message->testmode = $data['testmode'];
            $resp_decode->message->country_code = $_SESSION['sessionCountry'];
            $resp_decode->message->custom_config = $_SESSION['custom_config'];
            // Google Pay / Apple Pay express upsells: when the no-thanks popup
            // downsell was accepted, tell the client to fire the downsell Everflow event.
            $dsEfEventId = $this->resolveDownsellEverflowEventId($data['page']);
            if ($dsEfEventId !== null) {
                $resp_decode->message->everflowEventId = $dsEfEventId;
            }
            if(!isset($data['testmode'])){
                unset($resp_decode->message->testmode);
            }
            if(!isset($data['lang'])){
                unset($resp_decode->message->lang);
            } else if(isset($_SESSION['lang'])){
                $resp_decode->message->lang = $_SESSION['lang'];
            } else if($data['lang']!="") {
                $resp_decode->message->lang = $data['lang'];
            } else {
                $resp_decode->message->lang = $this->targetLanguage;
            }

            echo json_encode([
                "result" => $resp_decode->result,
                "message" => $resp_decode->message
            ]);
    }

    // Release a Stripe Express payment that must not be kept because Checkout Champ has no order for it:
    // an authorization (requires_capture) is canceled, an already captured payment (succeeded) is refunded.
    // Returns 'canceled' / 'refunded', or null when it could not be released (e.g. processing). Never throws.
    private function stripeExpressReleasePayment($paymentIntent){
            try {
                if ($paymentIntent->status === 'requires_capture') {
                    $paymentIntent->cancel();
                    return 'canceled';
                }
                if ($paymentIntent->status === 'succeeded') {
                    \Stripe\Refund::create(['payment_intent' => $paymentIntent->id]);
                    return 'refunded';
                }
            } catch (\Exception $e) {
                error_log("stripeExpressReleasePayment: failed to release PaymentIntent ".$paymentIntent->id." (".$paymentIntent->status."): ".$e->getMessage());
            }
            return null;
    }

    // Mark upsell products as taken in the session so a resubmit can never charge them again
    private function stripeExpressUpsellMarkTaken($productIds){
            $sessionItems = (array)($_SESSION['order_data_'.$this->campaignId]['items'] ?? []);
            foreach ($productIds as $productId) {
                $sessionItems[] = (object)['productId' => $productId];
            }
            $_SESSION['order_data_'.$this->campaignId]['items'] = $sessionItems;
    }

    // Decide what to do with the Checkout Champ order from a confirmed Stripe Express PaymentIntent status.
    // Returns ['action' => 'approve' | 'pending' | 'decline', 'reason' => string]
    //   succeeded               -> approve  funds received
    //   processing              -> pending  asynchronous payment (e.g. bank debit), outcome known later: keep it in QA
    //   requires_capture        -> capture  separate capture: capture now, then re-check the status
    //   requires_action         -> decline  customer authentication (3D Secure) needed, not supported server side
    //   requires_payment_method -> decline  payment failed / was not collected
    //   requires_confirmation   -> decline  never confirmed
    //   canceled                -> decline
    // Every decline releases the PaymentIntent (cancel) so nothing is left pending on the customer's card.
    // $paymentIntent is passed by reference because a capture returns the updated PaymentIntent. Never throws.
    private function stripeExpressResolvePaymentIntent(&$paymentIntent){
            $status = $paymentIntent->status;
            $lastError = $paymentIntent->last_payment_error->message ?? null;

            switch ($status) {
                case 'succeeded':
                    return ['action' => 'approve', 'reason' => "Payment status: succeeded"];

                case 'processing':
                    return ['action' => 'pending', 'reason' => "Payment status: processing (asynchronous payment, waiting for the funds)"];

                case 'requires_capture':
                    // Uncaptured / partially captured: the CRM order already exists, so capture what is authorized
                    try {
                        $paymentIntent = $paymentIntent->capture();
                    } catch (\Exception $e) {
                        $this->stripeExpressCancelPaymentIntent($paymentIntent);
                        return ['action' => 'decline', 'reason' => "Payment status: requires_capture, capture failed: ".$e->getMessage()];
                    }
                    if ($paymentIntent->status === 'succeeded') {
                        return ['action' => 'approve', 'reason' => "Payment status: succeeded (captured)"];
                    }
                    if ($paymentIntent->status === 'processing') {
                        return ['action' => 'pending', 'reason' => "Payment status: processing after capture (waiting for the funds)"];
                    }
                    $this->stripeExpressCancelPaymentIntent($paymentIntent);
                    return ['action' => 'decline', 'reason' => "Payment status after capture: ".$paymentIntent->status];

                case 'requires_action':
                    $this->stripeExpressCancelPaymentIntent($paymentIntent);
                    return ['action' => 'decline', 'reason' => "Payment status: requires_action (customer authentication such as 3D Secure is required)"];

                case 'requires_payment_method':
                    $this->stripeExpressCancelPaymentIntent($paymentIntent);
                    return ['action' => 'decline', 'reason' => "Payment status: requires_payment_method (payment failed".($lastError ? ": ".$lastError : "").")"];

                case 'requires_confirmation':
                    $this->stripeExpressCancelPaymentIntent($paymentIntent);
                    return ['action' => 'decline', 'reason' => "Payment status: requires_confirmation (payment was not confirmed)"];

                case 'canceled':
                    $cancelReason = $paymentIntent->cancellation_reason ?? null;
                    return ['action' => 'decline', 'reason' => "Payment status: canceled".($cancelReason ? " (".$cancelReason.")" : "")];

                default:
                    $this->stripeExpressCancelPaymentIntent($paymentIntent);
                    return ['action' => 'decline', 'reason' => "Payment status: ".$status." (unexpected)"];
            }
    }

    // Cancel a Stripe Express PaymentIntent that will not be completed so no funds stay held.
    // Only the statuses Stripe allows to cancel are canceled. Never throws.
    private function stripeExpressCancelPaymentIntent($paymentIntent){
            try {
                $cancelable = ['requires_payment_method', 'requires_capture', 'requires_confirmation', 'requires_action'];
                if (in_array($paymentIntent->status, $cancelable, true)) {
                    $paymentIntent->cancel();
                }
            } catch (\Exception $e) {
                error_log("stripeExpressCancelPaymentIntent: failed to cancel PaymentIntent ".$paymentIntent->id.": ".$e->getMessage());
            }
    }

    // Stripe Express payment is still processing (asynchronous payment method): the Checkout Champ order/upsell
    // is left in QA (not approved, not declined), logged and noted. The PaymentIntent is flagged with
    // metadata cocQaPending=1 so stripe-webhook.php APPROVES it on payment_intent.succeeded
    // or DECLINES it on payment_intent.payment_failed / payment_intent.canceled.
    private function stripeExpressPendingOrder($logType, $orderId, $customerId, $paySource, $reason, $logData, $paymentIntent, $stripeCustomerId){
            error_log("stripeExpress: ".$logType." order ".$orderId." left in QA, PaymentIntent ".$paymentIntent->id." is ".$paymentIntent->status);

            try {
                \Stripe\PaymentIntent::update($paymentIntent->id, [
                    'metadata' => [
                        'cocQaPending'  => '1',
                        'orderId'       => (string)$orderId,
                        'cocCustomerId' => (string)$customerId
                    ]
                ]);
            } catch (\Exception $e) {
                error_log("stripeExpressPendingOrder: failed to flag PaymentIntent ".$paymentIntent->id." as pending: ".$e->getMessage());
            }

            $this->logWalletImportError(
                $logType,
                array_merge($logData, ['orderId' => $orderId]),
                json_encode(["result" => "PENDING", "message" => $reason.". Order left in QA, the Stripe webhook approves it once the payment succeeds or declines it if it fails."]),
                $paymentIntent,
                $stripeCustomerId
            );

            if (!empty($customerId)) {
                $this->customer_add_note([
                    "customerId" => $customerId,
                    "message" => $orderId." PENDING in QA using Stripe Express Checkout. It is approved automatically when the Stripe payment succeeds, declined if it fails (Stripe webhook). Stripe Customer id: ".$stripeCustomerId.
                                ", Payment Type: ".$paySource.
                                ", Payment Intent Id: ".$paymentIntent->id.
                                ", Reason: ".$reason
                ]);
            }
    }

    // Record a declined Stripe Express (Apple Pay / Google Pay / Link) upsell in Checkout Champ.
    // The main order is already paid, so it is NOT QA declined; the decline is stored as a customer note.
    private function stripeExpressUpsellDeclineImport($data, $declineReason, $paymentIntentId){

            $orderData = $_SESSION['order_data_'.$this->campaignId] ?? [];
            // read products directly, extractOrders() would overwrite the stored ordered products in session
            $productList = [];
            foreach (($data['products'] ?? []) as $product) {
                $product = (array)$product;
                $productList[] = ($product['productId'] ?? '')." x".($product['quantity'] ?? 1);
            }

            if (!empty($orderData['customerId'])) {
                $this->customer_add_note([
                    "customerId" => $orderData['customerId'],
                    "message" => "Upsell declined for order: ".$orderData['orderId']." using Stripe Express Checkout. Stripe Customer id: ".$orderData['walletCustomerId'].
                                ", Payment Type: ".$orderData['paySource'].
                                ", Payment Intent Id: ".$paymentIntentId.
                                ", Products: ".implode(", ", $productList).
                                ", Amount: ".$data['amount']." ".$data['currency'].
                                ", Reason: ".$declineReason
                ]);
            }

            echo json_encode([
                        "result" => "ERROR",
                        "message" => $this->deepLTranslate("Upsell Transaction Declined"),
                        "decline" => true
            ]);
    }

    private function stripePaymentIntentKlarna($data){
           $secretKey = $this->stripeKeys['live_secretKey'];
            if ($data["testmode"]=="true" || $data["testmode"]==true){
                $secretKey=$this->stripeKeys['sandbox_secretKey'];
            }

             // Ensure Stripe SDK loaded
            if (!class_exists(\Stripe\Stripe::class)) {
                echo json_encode(["result"=>"ERROR","message"=>$this->deepLTranslate("Stripe SDK not loaded. Did you run composer require stripe/stripe-php?")]);
                return;
            }

            \Stripe\Stripe::setApiKey($secretKey); 

            try {
                $intent = \Stripe\PaymentIntent::create([
                    'amount' => $data['amount'] ?? 1000,
                    'currency' => strtolower($data['currency'] ?? 'usd'),
                    'payment_method_types' => ['klarna'], 
                ]);
                echo json_encode(['clientSecret' => $intent->client_secret]);
            } catch (Exception $e) {
                http_response_code(400);
                echo json_encode(['error' => $e->getMessage()]);
            }

    }

    /* Looks up the Everflow timezone_id for EVERFLOW_TIMEZONE (e.g. "America/New_York", default "UTC")
     * via GET /v1/meta/timezones. Cached in a temp file for a day since the list rarely changes;
     * falls back to 67 (Everflow's UTC id) if the lookup fails.
     *----------------------------------------------------------------------------------------------------
     */
    private function getEverflowTimezoneId($apiKey) {
        $defaultTimezoneId = 67;
        $timezone = getenv('EVERFLOW_TIMEZONE') ?: 'UTC';
        $cacheFile = sys_get_temp_dir().'/everflow_timezones_'.md5($apiKey).'.json';

        $timezones = null;
        if (is_file($cacheFile) && (time() - filemtime($cacheFile)) < 86400) {
            $timezones = json_decode(file_get_contents($cacheFile), true);
        }

        if (!is_array($timezones)) {
            $ch = curl_init("https://api.eflow.team/v1/meta/timezones");
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPGET        => true,
                CURLOPT_TIMEOUT        => 5,
                CURLOPT_HTTPHEADER     => [
                    'Accept: application/json',
                    'X-Eflow-Api-Key: '.$apiKey
                ],
            ]);
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            $resp = json_decode($response, true);
            if ($httpCode == 200 && isset($resp['timezones']) && is_array($resp['timezones'])) {
                $timezones = $resp['timezones'];
                @file_put_contents($cacheFile, json_encode($timezones));
            } else {
                error_log("Everflow timezones lookup failed (HTTP ".$httpCode."), using timezone_id ".$defaultTimezoneId);
                return $defaultTimezoneId;
            }
        }

        foreach ($timezones as $tz) {
            if (strcasecmp($tz['timezone'] ?? '', $timezone) === 0 || strcasecmp($tz['timezone_name'] ?? '', $timezone) === 0) {
                return (int)$tz['timezone_id'];
            }
        }

        error_log("Everflow timezone '".$timezone."' not found, using timezone_id ".$defaultTimezoneId);
        return $defaultTimezoneId;
    }

    /* Creates the Everflow conversion server side (replaces the browser EF.conversion() SDK call)
     * through the Everflow Network API "Create Conversions with Transaction IDs"
     * (POST /v1/networks/conversions/reporting/transaction_ids). Needs EVERFLOW_API_KEY in .env,
     * optional EVERFLOW_TIMEZONE (IANA name, default UTC) to pick the timezone_id.
     *----------------------------------------------------------------------------------------------------
     */
    private function everflowCreateConversion($data) {
        $sessionOrder = $_SESSION['order_data_'.$this->campaignId] ?? null;
        $transactionId = trim($data['transaction_id'] ?? '');
        $eventId = (int)($data['event_id'] ?? 0);
        $offerId = (int)(($data['offer_id'] ?? '') !== '' ? $data['offer_id'] : $this->everflowOfferId);

        // only allow conversions for the order placed in this session
        if (empty($sessionOrder['orderId']) || (string)$sessionOrder['orderId'] !== (string)($data['orderId'] ?? '')) {
            echo json_encode(["result" => "ERROR", "message" => "Order not found in session"]);
            return;
        }

        // the browser resets its EF.click transaction id after the base conversion on the first upsell page,
        // so the order keeps its transaction id here for the upsell conversions that follow
        $orderTransactionKey = 'ef_transaction_id_'.$this->campaignId;
        if ($transactionId === '') {
            $transactionId = $_SESSION[$orderTransactionKey][$sessionOrder['orderId']] ?? '';
        } else {
            $_SESSION[$orderTransactionKey] = [$sessionOrder['orderId'] => $transactionId]; // current order only
        }

        if ($transactionId === '' || $offerId <= 0) {
            echo json_encode(["result" => "ERROR", "message" => "Missing transaction_id or offer_id"]);
            return;
        }

        // one conversion per order/event, so retries or reloads do not double count
        $sentKey = $sessionOrder['orderId'].'_'.$eventId;
        if (!empty($_SESSION['ef_conversion_sent_'.$this->campaignId][$sentKey])) {
            echo json_encode(["result" => "SUCCESS", "message" => "Already sent", "alreadySent" => true, "transaction_id" => $transactionId]);
            return;
        }

        $apiKey = getenv('EVERFLOW_API_KEY');
        if (!$apiKey) {
            echo json_encode(["result" => "ERROR", "message" => "Everflow API key is not configured"]);
            return;
        }

        $payload = [
            "is_now"          => true,
            "offer_id"        => $offerId,
            "event_id"        => $eventId,
            "timezone_id"     => $this->getEverflowTimezoneId($apiKey),
            "transaction_ids" => [$transactionId],
            "order_id"        => (string)($data['order_id'] ?? $sessionOrder['orderId']),
            "internal_notes"  => "Created via Network API (Create Conversions with Transaction IDs)",
        ];

        if (isset($data['amount']) && is_numeric($data['amount'])) {
            $payload["sale_amount"] = (float)$data['amount'];
        }

        // ISO 4217 code of the sale amount, falls back to the campaign currency
        $currency = strtoupper(trim((string)($data['currency'] ?? '') !== '' ? $data['currency'] : ($this->currency ?? '')));
        if (preg_match('/^[A-Z]{3}$/', $currency)) {
            $payload["currency"] = $currency;
        }

        $ch = curl_init("https://api.eflow.team/v1/networks/conversions/reporting/transaction_ids");
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload),
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'X-Eflow-Api-Key: '.$apiKey
            ],
        ]);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        $resp = json_decode($response, true);
        if ($httpCode == 200 && !empty($resp['result'])) {
            $_SESSION['ef_conversion_sent_'.$this->campaignId][$sentKey] = true;
            echo json_encode(["result" => "SUCCESS", "message" => "Conversion created", "transaction_id" => $transactionId]);
        } else {
            error_log("Everflow create conversion failed (HTTP ".$httpCode."): ".($curlError ?: $response));
            echo json_encode(["result" => "ERROR", "message" => "Everflow API request failed"]);
        }
    }
    
    public function turnstileSiteKey(){
        if(isset($_GET['turnstile']) && $_GET['turnstile']=="passed"){
            return '<div id="cf_turnstile_token" style="margin-top:10px;" class="cf-turnstile" data-size="flexible" data-sitekey="1x00000000000000000000AA" data-language="'.$this->targetLanguage.'"></div>';
        }else if(isset($_GET['turnstile']) && $_GET['turnstile']=="blocked"){
            return '<div id="cf_turnstile_token" style="margin-top:10px;" class="cf-turnstile" data-size="flexible" data-sitekey="2x00000000000000000000AB" data-language="'.$this->targetLanguage.'"></div>';            
        }else{
            return '<div id="cf_turnstile_token" style="margin-top:10px;" class="cf-turnstile" data-size="flexible" data-sitekey="0x4AAAAAADTT7cQJOJouNsQK" data-language="'.$this->targetLanguage.'"></div>';
        }
       
    }

    private function turnstileCaptcha($data){

        //start CF turnstile
        $turnstile_secret = "0x4AAAAAADTT7UBsR82Cqcy1iCTef4_8lmQ";
        if(isset($data['turnstile']) && $data['turnstile']=="passed"){
           $turnstile_secret = "1x0000000000000000000000000000000AA";
        }else if(isset($data['turnstile']) && $data['turnstile']=="blocked"){
           $turnstile_secret = "2x0000000000000000000000000000000AA";     
        }

        $turnstile_token  = $data['cf_turnstile_token'] ?? '';
        $user_ip          = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'];
        if(!isset($data['cf_turnstile_token'])){
            return ""; //meaning to captcha applied or no turnstile applied
        }else if (empty($turnstile_token)) {                    
            return "Verification required.";
        }else if($turnstile_token=="no-captcha"){
            return ""; //meaning to captcha applied or no turnstile applied
        }

        $ch = curl_init('https://challenges.cloudflare.com/turnstile/v0/siteverify');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query([
                'secret'   => $turnstile_secret,
                'response' => $turnstile_token,
                'remoteip' => $user_ip,
            ]),
            CURLOPT_TIMEOUT        => 5,
        ]);
        $response = curl_exec($ch);
        curl_close($ch);

        $result = json_decode($response, true);
        
        if (empty($result['success'])) {            
            error_log('Turnstile failed: ' . print_r($result, true));
            return "Verification failed. Please try again.";
        }
        
        return "";
        //end CF turnstile
    }

    //Runs a payment call protected by the one time page token.
    //The token is cleared on every successful purchase, so when the browser retries a request whose response
    //never arrived ("TypeError: Failed to fetch" / "Load failed"), the response of the purchase already made
    //with that token is replayed instead of rejecting it (or charging again).
    //A retry sent while the first request is still running waits on the session lock, then gets the replay.
    private function tokenProtectedCall($data, $method) {
        $token = isset($data['token_']) ? (string)$data['token_'] : '';
        $replayKey = $data['call_type'].'_'.$token;

        if ($token !== '' && isset($_SESSION['completed_requests'][$replayKey])) {
            echo $_SESSION['completed_requests'][$replayKey];
            exit;
        }

        if ($token === '' || !isset($_SESSION['token']) || $token !== $_SESSION['token']) {
            echo json_encode([
                "result" => "ERROR",
                "message" => $this->deepLTranslate("Invalid Request. Please reload the page.")
            ]);
            exit;
        }

        ob_start();
        $this->$method($data);
        $output = ob_get_clean();

        if (!isset($_SESSION['token'])) { //token cleared: the purchase succeeded
            $completed = isset($_SESSION['completed_requests']) ? $_SESSION['completed_requests'] : [];
            $completed[$replayKey] = $output;
            $_SESSION['completed_requests'] = array_slice($completed, -5, 5, true); //keep only the latest ones
        }

        echo $output;
    }

    private function handlePOST() {
        // Check if required form fields are set
        $data = json_decode(file_get_contents("php://input"), true);

        if (json_last_error() !== JSON_ERROR_NONE || !isset($data['call_type'])) {
            http_response_code(400);
            echo json_encode([
                "result" => "ERROR",
                "message" => $this->deepLTranslate("Invalid or missing 'call_type'")
            ]);
            exit;
        }
        
        

        switch($data['call_type']){
            case 'leads_import':
                $this->leads_import($data);
                break;

            case 'campaign_query':
                $this->campaign_query();
                break;

            case 'order_import':                
                $this->tokenProtectedCall($data, 'importOrder');
                break;

            case 'get_paypalURL':
                $this->tokenProtectedCall($data, 'get_paypalURL');
                break;
            case 'get_paypalURL_direct_api':
                $this->tokenProtectedCall($data, 'get_paypalURL_direct_api');
                break;

            case 'paypal_transaction_confirm':
                $this->paypal_transaction_confirm($data);
                break;
    
            case 'no_upsell':
                $this->noUpsellClick($data);
                break;

            case 'yes_upsell':
                $this->tokenProtectedCall($data, 'importUpsell');               
                break;
            
            case 'click_import_thankyou':
                 $params=array( 
                    "sessionId"         => $_SESSION['session_id_'.$this->campaignId],
                    "pageType"			=> "thankyouPage",				
                    "userAgent" 		=> $data["userAgent"],
                    "requestUri" 		=> urlencode($data['requestUri']),
                    "campaignId"        => $this->campaignId
                );                
                $resp=$this->import_click($params);
                $resp_decode = json_decode($resp);
                
                $resp=$this->confirm_order($data['orderId']);   
                if($resp_decode->result=="SUCCESS"){
                     echo json_encode([
                        "result" => $resp_decode->result,
                        "message" => $resp_decode->message
                    ]);    
                                
                }                
                break;
            case 'stripe_express_order_import':
                 $this->tokenProtectedCall($data, 'stripeExpressOrderImport');
                break;

            case 'stripe_express_order_import_upsell':
                 $this->tokenProtectedCall($data, 'stripeExpressUpsellImport');

                break;

            case 'payment_intent_klarna':

                $this->tokenProtectedCall($data, 'stripePaymentIntentKlarna');
                break;

            case 'order_import_klarna':

                $this->tokenProtectedCall($data, 'importOrderKlarna');
                break;

            case 'order_import_prepaid':

                $this->tokenProtectedCall($data, 'importOrderPrepaid');
                break;

            case 'ef_create_conversion':
                // no token check: the token is cleared on every successful purchase, and this call
                // always fires after one. everflowCreateConversion only accepts the session's own order.
                $this->everflowCreateConversion($data);
                break;

            case 'ef_direct_link':
                if (isset($data['trans_id'])) {
                    $_SESSION['direct_link_'.$this->campaignId]=$data['trans_id'];
                }
                break;
            
        }
       
        
    }
}

