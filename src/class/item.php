<?php

class Item
{
	private $db_obj;


  function __construct($db_obj) {
   $this->db_obj=$db_obj;
  }
  
  /**
   * Return the correct name/slug column names based on SITE_LANG.
   * Provides a stable, language-aware column map used by all multilingual queries.
   *
   * @return array{name: string, slug: string}
   */
  public static function langCols_CC(): array
  {
      $lang = defined('SITE_LANG') && SITE_LANG === 'bg' ? 'bg' : 'en';
      return [
          'name' => 'name_' . $lang,
          'slug' => 'slug_' . $lang,
      ];
  }

  /**
   * The pre-order date if it is today or later, otherwise null. This is the ONLY rule for
   * "the item is on pre-order" (stock is not looked at: the date is cleared in the WMS when
   * the goods arrive). New SQL must use the same rule: preorder_date >= CURDATE().
   */
  public static function activePreorderDate_CC(?string $date): ?string
  {
      return $date !== null && $date !== '' && $date >= date('Y-m-d') ? $date : null;
  }

  /** True if the product exists and is visible on this site. */
  public function isItemVisible_CC(int $itemId): bool
  {
        $sql = $this->db_obj->prepare(
            'SELECT 1
             FROM items_main AS im
             INNER JOIN item_translations AS it
                 ON it.item_id = im.id AND it.lang = ?
             WHERE im.id = ? AND im.unvisible = 0 AND it.is_active = 1'
        );
        $sql->execute([defined('SITE_LANG') ? SITE_LANG : 'en', $itemId]);

        return $sql->fetchColumn() !== false;
  }

  /**
   * Basic data of the given products for the wishlist page, keyed by product id.
   *
   * @param int[] $ids
   * @return array<int, array{name: string, url: string, pic: string, available: bool}>
   */
  public function getItemsByIds_CC(array $ids): array
  {
        if ($ids === []) {
            return [];
        }

        $slug  = self::langCols_CC()['slug'];
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $sql   = $this->db_obj->prepare(
            "SELECT im.id, it.name, it.url, im.unvisible, it.is_active, m.{$slug} AS cat_slug, f.file_name
             FROM items_main AS im
             INNER JOIN item_translations AS it ON it.item_id = im.id AND it.lang = ?
             LEFT JOIN menu AS m  ON m.id = im.category
             LEFT JOIN files AS f ON f.id_items = im.id AND f.application = 'miniPic'
             WHERE im.id IN ({$marks})"
        );
        $sql->execute(array_merge([defined('SITE_LANG') ? SITE_LANG : 'en'], array_values($ids)));

        $result = [];
        foreach ($sql->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $id = (int) $row['id'];
            $result[$id] = [
                'name'      => (string) $row['name'],
                'url'       => '/' . $row['cat_slug'] . '/' . $row['url'],
                'pic'       => $row['file_name'] ? "/items_pic/{$id}/" . rawurlencode($row['file_name']) : '',
                'available' => (int) $row['unvisible'] === 0 && (int) $row['is_active'] === 1,
            ];
        }

        return $result;
  }

  /**
   * Current data of buyable variants for the cart, keyed by variant id.
   *
   * A variant that is hidden, is a model heading, or belongs to an invisible or inactive
   * item is NOT in the result. For Cart_CC::refresh_CC() that means "no longer sold".
   * The price is a decimal string with two decimals, never a float.
   *
   * @param int[] $variantIds
   * @return array<int, array{item_id: int, name: string, model: string, size: ?string, code: string,
   *                          price: string, in_stock: int, preorder_date: ?string, pic: string, url: string}>
   */
  public function getCartVariants_CC(array $variantIds): array
  {
        $variantIds = array_values(array_unique(array_filter(array_map('intval', $variantIds), static fn (int $id): bool => $id > 0)));

        if ($variantIds === []) {
            return [];
        }

        $slug  = self::langCols_CC()['slug'];
        $marks = implode(',', array_fill(0, count($variantIds), '?'));
        $sql   = $this->db_obj->prepare(
            "SELECT v.id, v.item_id, v.code, v.size, COALESCE(m.name, v.name) AS model_name,
                    CAST(v.price AS DECIMAL(10,2)) AS price, v.instock,
                    COALESCE(NULLIF(m.pic_name, ''), NULLIF(v.pic_name, '')) AS model_pic,
                    it.name, it.url, mn.{$slug} AS cat_slug, f.file_name, im.preorder_date
             FROM item_variants AS v
             INNER JOIN items_main AS im ON im.id = v.item_id
             INNER JOIN item_translations AS it ON it.item_id = im.id AND it.lang = ?
             LEFT JOIN item_variants AS m ON m.id = v.model_id AND m.is_model = 1
             LEFT JOIN menu AS mn ON mn.id = im.category
             LEFT JOIN files AS f ON f.id_items = im.id AND f.application = 'miniPic'
             WHERE v.id IN ({$marks})
               AND v.unvisible = 0 AND (v.is_model = 0 OR v.only_model = 1)
               AND im.unvisible = 0 AND it.is_active = 1"
        );
        $sql->execute(array_merge([defined('SITE_LANG') ? SITE_LANG : 'en'], $variantIds));

        $result = [];
        foreach ($sql->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $itemId = (int) $row['item_id'];
            $result[(int) $row['id']] = [
                'item_id'  => $itemId,
                'name'     => (string) $row['name'],
                'model'    => (string) $row['model_name'],
                'size'     => $row['size'] !== null && $row['size'] !== '' ? (string) $row['size'] : null,
                'code'     => (string) $row['code'],
                'price'    => (string) $row['price'],
                'in_stock' => (int) $row['instock'],
                // Date (Y-m-d) if the item is on pre-order, otherwise null.
                'preorder_date' => self::activePreorderDate_CC($row['preorder_date']),
                // The picture of the model if it has one, otherwise the small picture of the item.
                'pic'      => ($row['model_pic'] ?: $row['file_name'])
                    ? "/items_pic/{$itemId}/" . rawurlencode((string) ($row['model_pic'] ?: $row['file_name']))
                    : '',
                'url'      => '/' . $row['cat_slug'] . '/' . $row['url'],
            ];
        }

        return $result;
  }

  /**
   * Items that have NO variants to choose from: exactly one visible buyable row and it is the
   * simple row (not a model, not a size of a model). Only for these items a catalog page may add
   * to the basket directly; every other item needs a model/size chosen on its own page.
   *
   * @param int[] $itemIds
   * @return array<int, int> item id => id of its only variant
   */
  public function getSimpleVariantIds_CC(array $itemIds): array
  {
        $itemIds = array_values(array_unique(array_filter(array_map('intval', $itemIds), static fn (int $id): bool => $id > 0)));

        if ($itemIds === []) {
            return [];
        }

        $marks = implode(',', array_fill(0, count($itemIds), '?'));
        $sql   = $this->db_obj->prepare(
            "SELECT item_id, MIN(id) AS variant_id
             FROM item_variants
             WHERE item_id IN ({$marks})
               AND unvisible = 0 AND (is_model = 0 OR only_model = 1)
             GROUP BY item_id
             HAVING COUNT(*) = 1 AND MAX(is_model) = 0 AND MAX(model_id IS NOT NULL) = 0"
        );
        $sql->execute($itemIds);

        $result = [];
        foreach ($sql->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $result[(int) $row['item_id']] = (int) $row['variant_id'];
        }

        return $result;
  }

  public function getItemByURL($url)
  {
        $lang  = defined('SITE_LANG') ? SITE_LANG : 'en';
        $query = "SELECT im.id, it.name, it.price, im.ready, b.name, im.category,
                         b.id, b.logo_name, im.code, it.text, it.description, it.add_text,
                         im.preorder_date
                  FROM items_main AS im
                  INNER JOIN item_translations AS it
                      ON it.item_id = im.id AND it.lang = '{$lang}'
                  LEFT JOIN brands AS b ON im.brand = b.id
                  WHERE it.url = ? AND im.unvisible = 0 AND it.is_active = 1";

        $sql = $this->db_obj->prepare($query);
        $sql->bindValue(1, $url, PDO::PARAM_STR);
        $sql->execute();

        $arr = [];
        foreach ($sql as $row) {
            $arr['id']         = $row[0];
            $arr['name']       = $row[1];
            $arr['price']      = $row[2];
            $arr['ready']      = $row[3];
            $arr['brands']     = $row[4];
            $arr['category']   = $row[5];
            $arr['brand_id']   = $row[6];
            $arr['brand_file'] = $row[7];
            $arr['code']       = $row[8];
            $arr['text']       = $row[9];
            $arr['seo']        = $row[10];
            $arr['add_file']   = $row[11];
            $arr['preorder_date'] = self::activePreorderDate_CC($row[12]);
        }
//echo ("kaval - ".$arr['brands']);

        if (empty($arr)) {
            return [];
        }
        $arr['text'] = $this->cleanHtmlDescription((string)($arr['text'] ?? ''));
        return $arr;
  }


    /**
     * Save or update knife dimensional specs in item_knife_specs.
     */
    public function saveKnifeSpecs_CC(int $itemId, array $specs): void
    {
        $stmt = $this->db_obj->prepare(
            'INSERT INTO item_knife_specs
                 (item_id, blade_length_mm, cutting_edge_mm, closed_length_mm,
                  overall_length_mm, blade_thickness_mm, weight_g)
             VALUES (:id, :bl, :ce, :cl, :ol, :bt, :wg)
             ON DUPLICATE KEY UPDATE
                 blade_length_mm    = VALUES(blade_length_mm),
                 cutting_edge_mm    = VALUES(cutting_edge_mm),
                 closed_length_mm   = VALUES(closed_length_mm),
                 overall_length_mm  = VALUES(overall_length_mm),
                 blade_thickness_mm = VALUES(blade_thickness_mm),
                 weight_g           = VALUES(weight_g),
                 updated_at         = NOW()'
        );
        $stmt->execute([
            ':id' => $itemId,
            ':bl' => $specs['blade_length_mm'],
            ':ce' => $specs['cutting_edge_mm'],
            ':cl' => $specs['closed_length_mm'],
            ':ol' => $specs['overall_length_mm'],
            ':bt' => $specs['blade_thickness_mm'],
            ':wg' => $specs['weight_g'],
        ]);
    }

    /**
     * Fetch existing knife specs row for WMS pre-population.
     */
    public function getKnifeSpecsById_CC(int $itemId): ?array
    {
        $stmt = $this->db_obj->prepare(
            'SELECT blade_length_mm, cutting_edge_mm, closed_length_mm,
                    overall_length_mm, blade_thickness_mm, weight_g
             FROM item_knife_specs WHERE item_id = ? LIMIT 1'
        );
        $stmt->execute([$itemId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Return current filter_values linked to an item for a given group.
     * Used in WMS to pre-populate steel and origin autocomplete fields.
     */
    public function getItemFilterValuesByGroup_CC(int $itemId, int $groupId): array
    {
        $stmt = $this->db_obj->prepare(
            'SELECT fv.id, fv.name_en AS name, fv.code
             FROM item_filter_map fm
             JOIN filter_values fv ON fv.id = fm.filter_value_id
             WHERE fm.item_id = ? AND fm.filter_group_id = ? AND fv.is_active = 1
             ORDER BY fv.sort_order, fv.id'
        );
        $stmt->execute([$itemId, $groupId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Returns knife specifications and country of origin for a given item.
     * Returns empty array if the item is not in the Knives category (id=1).
     *
     * @return array{specs: array|null, origin: string|null}
     */
    public function getKnifeDetails_CC(int $itemId, int $categoryId): array
    {
        if ($categoryId !== 1) {
            return ['specs' => null, 'steel' => null, 'origin' => null];
        }

        $result = ['specs' => null, 'steel' => null, 'origin' => null];

        // Numerical specs
        $stmt = $this->db_obj->prepare(
            'SELECT blade_length_mm, cutting_edge_mm, closed_length_mm,
                    overall_length_mm, blade_thickness_mm, weight_g
             FROM item_knife_specs
             WHERE item_id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $itemId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row !== false) {
            $result['specs'] = $row;
        }

        $nameCol = self::langCols_CC()['name'];

        // Blade steel type(s) — a knife may have more than one (e.g. Damascus)
        $stmt = $this->db_obj->prepare(
            "SELECT COALESCE(NULLIF(fv.{$nameCol}, ''), fv.name_en)
             FROM item_filter_map fm
             JOIN filter_values fv ON fv.id = fm.filter_value_id
             JOIN filter_groups fg ON fg.id = fm.filter_group_id
             WHERE fm.item_id     = :id
               AND fg.code        = 'blade_steel'
               AND fg.category_id = 1
             ORDER BY fv.sort_order"
        );
        $stmt->execute([':id' => $itemId]);
        $steels = $stmt->fetchAll(PDO::FETCH_COLUMN);
        if (!empty($steels)) {
            $result['steel'] = implode(', ', $steels);
        }

        // Country of origin
        $stmt = $this->db_obj->prepare(
            "SELECT COALESCE(NULLIF(fv.{$nameCol}, ''), fv.name_en)
             FROM item_filter_map fm
             JOIN filter_values fv ON fv.id  = fm.filter_value_id
             JOIN filter_groups fg ON fg.id  = fm.filter_group_id
             WHERE fm.item_id     = :id
               AND fg.code        = 'origin'
               AND fg.category_id = 1
             LIMIT 1"
        );
        $stmt->execute([':id' => $itemId]);
        $origin = $stmt->fetchColumn();
        if ($origin !== false && $origin !== '') {
            $result['origin'] = (string)$origin;
        }

        return $result;
    }


    private  function cleanHtmlDescription(string $html): string
    {
        // Remove &nbsp; only paragraphs: <p>&nbsp;</p>
        $html = preg_replace('/<p[^>]*>\s*(&nbsp;|\s)*\s*<\/p>/i', '', $html);

        // Remove completely empty paragraphs: <p></p>
        $html = preg_replace('/<p[^>]*>\s*<\/p>/i', '', $html);

        // Remove multiple consecutive line breaks/whitespace between tags
        $html = preg_replace('/(\s*\n\s*){2,}/', "\n", $html);

        // Trim the result
        $html = trim($html);

        return $html;
    }
  
  public function getCategory ($id)
  {
  	$name="";
      $sql = $this->db_obj->prepare("SELECT name  FROM menu WHERE id = ?");
		 	$sql->bindValue(1, $id, PDO::PARAM_INT);
     	$sql->execute();
     	//$errors = $sql->errorInfo();
			//var_dump($errors);    	 	 						
					
					foreach ($sql as $row)
					        {	    				        				        
					        $name=$row[0];
					        }	
					        			
			 if ($name=="") return false;
			 else return $name;
  }
  
  public function getCategoryTree ($id) // Връща името на категорията 
  {
  		$sql = $this->db_obj->prepare("SELECT inherit, name  FROM menu WHERE id = ?");
		 	$sql->bindValue(1, $id, PDO::PARAM_INT);
     	$sql->execute();
     	//$errors = $sql->errorInfo();
			//var_dump($errors);    	 	 						
      $inherit = null;
      $name1 = "";
      $name2 = "";

					foreach ($sql as $row)
					        {	    				        				        
					        $inherit=$row[0];
					        $name1=$row[1];
					        }	
					        
			 if ($inherit===0 or $inherit==="")
			 {
			 	$cat[0]['name']=$name1;
			 	$cat[0]['id']=$id;
			 	return $cat;
			 }
			 else
			 {
                 $inherit1=null;
			     $sql1 = $this->db_obj->prepare("SELECT inherit, name  FROM menu WHERE id = ?");
				 	  $sql1->bindValue(1, $inherit, PDO::PARAM_INT);
		     	  $sql1->execute();
		     	  //$errors = $sql->errorInfo();
					  //var_dump($errors);    	 	 						
							
							foreach ($sql1 as $row1)
							        {	    				        				        
							        $inherit1=$row1[0];
							        $name2=$row1[1];
							        }
							        
						if ($inherit1===0 or $inherit1==="")
						 {
						 	$cat[0]['name']=$name2;
			 	      $cat[0]['id']=$inherit;
			 	      $cat[1]['name']=$name1;
			 	      $cat[1]['id']=$id;
						 	return $cat;
						 }
						 else
						 {
						 	$cat[0]['name']=$this->getCategory($inherit1);
			 	      $cat[0]['id']=$inherit1;
			 	      $cat[1]['name']=$name2;
			 	      $cat[1]['id']=$inherit;
			 	      $cat[2]['name']=$name1;
			 	      $cat[2]['id']=$id;
			 	      return $cat;
						 }	        	
			 }		        			
			
  }
  
  public function getSpecialItem () {
  	    $query_string="           SELECT    items.id,
  	 	 																			items.name,
  	 	 																			items.price,
  	 	 																			brands.name,
  	 	 																			items.url,
  	 	 																			files.file_name,
  	 	 																			items.special_name
  	 	 	                             FROM items, brands, files
  	 	 	                             WHERE items.special_name !=''
  	 	 	                              AND items.unvisible = '0'
  	 	 	                              AND items.brand=brands.id
  	 	 	                              AND files.application='specialPic'
  	                                  AND items.id=files.id_items
  	                                 ORDER by update_time DESC LIMIT 5";
  	                                 	 	 	  	 	 	
  	 	 	$sql = $this->db_obj->query($query_string);    	 	 	
				//$errors = $sql->errorInfo();
				//var_dump($errors);
				
				$i=0;
				foreach ($sql as $row)
				        {
				        $file_name=$row[5];				        			        
				        $arr[$i][0]="<img src=\"items_pic/".$row[0]."/".$file_name."\" alt=\"$row[1] by $row[3]\" /></a>";
				        		    				        
				        $arr[$i][1]=$row[4];
				        $arr[$i][2]=$row[6];
				        
				        $i++;
				        }	
				       	$arr[5][0]=$i;		
			  return $arr;      //$arr is multidimesional array  
  }
  
  public function getRecommendedItem () {    	 	 	  	 	 	
  	 	 	$sql = $this->db_obj->query("SELECT items.id,
  	 	 																			items.name,
  	 	 																			items.price,
  	 	 																			brands.name,
  	 	 																			items.url,
  	 	 																			files.file_name
  	 	 	                             FROM items, brands, files
  	 	 	                             WHERE items.recommended =1
  	 	 	                              AND items.unvisible = '0'
  	 	 	                              AND items.brand=brands.id
  	 	 	                              AND files.application='miniPic'
  	                                  AND items.id=files.id_items
  	                                 ORDER by id DESC LIMIT 9");    	 	 	
				//$errors = $sql->errorInfo();
				//var_dump($errors);
				
				$i=0;
				foreach ($sql as $row)
				        {	    				        
				        $arr[$i][1]=mb_substr($row[1],0,55,'UTF-8');
				        $arr[$i][2]=$row[3];
				        $arr[$i][3]=$row[2]." лв.";

                            $arr[$i][6]= number_format(round($row[2] / 1.95583, 2),2, '.', '') ."  €";
				        
				        $url=$row[4];
				        $file_name=$row[5];
				        			        
				        $arr[$i][0]="<a href=\"$url\"><img src=\"items_pic/".$row[0]."/".$file_name."\" alt=\"$row[1] by $row[3]\" width=\"213\"/></a>";
				        $i++;
				        }				
			  return $arr;      //$arr is multidimesional array  
  }
  
  public function getNewItem () {    	 	 	  	 	 	
  	 	 	$sql = $this->db_obj->query("SELECT items.id,
  	 	 																			items.name,
  	 	 																			items.price,
  	 	 																			brands.name,
  	 	 																			items.url,
  	 	 																			files.file_name
  	 	 	                             FROM items, brands, files
  	 	 	                             WHERE items.brand=brands.id
  	 	 	                              AND items.unvisible = '0'
  	 	 	                              AND files.application='miniPic'
  	                                  AND items.id=files.id_items
  	                                 ORDER by id DESC LIMIT 9");    	 	 	
				//$errors = $sql->errorInfo();
				//var_dump($errors);
				
				$i=0;
				foreach ($sql as $row)
				        {	    				        
				        $arr[$i][1]=mb_substr($row[1],0,55,'UTF-8');
				        $arr[$i][2]=$row[3];
				        if ($row[2]<0.01) 
				         {
				         	$models=$this->getItemModels ($row[0]);
				         	$row[2]=$models[0]['price'];
				         	 if ($row[2]<0.01)
				         	 {				    
				         	 	$secondModels = $this-> getItemModelsSecond ($models[0][id]);
				         	 	$row[2]=$secondModels['price'][0];
				         	 }
				         }
				        $arr[$i][3]=$row[2]." лв.";

                        $arr[$i][6]= number_format(round($row[2] / 1.95583, 2),2, '.', '') ."  €";
				        
				        $url=$row[4];
				        $file_name=$row[5];
				        			        
				        $arr[$i][0]="<a href=\"$url\"><img src=\"items_pic/".$row[0]."/".$file_name."\" alt=\"$row[1] by $row[3]\" width=\"213\"/></a>";
				        
				        $i++;
				        }				
			  return $arr;      //$arr is multidimesional array      
  }
  
  public function getModelBasicPrice ($id)
  {
  	  $sql = $this->db_obj->prepare("SELECT MIN(price)  FROM items_models_basic WHERE id_items = ? AND unvisible=0");
		 	$sql->bindValue(1, $id, PDO::PARAM_INT);
     	$sql->execute();
     	//$errors = $sql->errorInfo();
			//var_dump($errors);    	 	 						
					
					foreach ($sql as $row)
					        {	    				        				        
					        $price=$row[0];
					        }
			if ($price>0) return 	$price;
			else return false;
  	
  }
  
  public function getBrandNameById ($id)
  {
  	$sql = $this->db_obj->prepare("SELECT name  FROM brands WHERE id = ?");
		 	$sql->bindValue(1, $id, PDO::PARAM_INT);
     	$sql->execute();
     	//$errors = $sql->errorInfo();
			//var_dump($errors);    	 	 						
					
					foreach ($sql as $row)
					        {	    				        				        
					        $name=$row[0];
					        }
			return $name;
  }
  
  public function getModelPrice ($id)
  {
  	  $sql = $this->db_obj->prepare("SELECT MIN(price)  FROM items_models WHERE id_items = ? AND unvisible=0");
		 	$sql->bindValue(1, $id, PDO::PARAM_INT);
     	$sql->execute();
     	//$errors = $sql->errorInfo();
			//var_dump($errors);    	 	 						
					
					foreach ($sql as $row)
					        {	    				        				        
					        $price=$row[0];
					        }
			if ($price>0) return 	$price;
			else return false;
  	
  }
  
  public function getCatalogByID ($id,$start, $lines_per_page ) {
  	$sql = $this->db_obj->prepare("SELECT
        i.id,
        i.name,
        i.price,
        b.name AS brand_name,
        i.url,
        f.file_name,
        i.position
    FROM
        items AS i
    LEFT JOIN
        brands AS b ON i.brand = b.id
    LEFT JOIN
        files AS f ON i.id = f.id_items AND f.application = 'miniPic'
    WHERE
        i.unvisible = '0'
        AND (i.category = ? OR i.subcategory = ? OR i.thirdcategory = ?)
    ORDER BY
        IF(i.position = '' OR i.position IS NULL, 1, 0), i.position   LIMIT $start, $lines_per_page");
  	                                    	 	 	
		$sql->bindValue(1, $id, PDO::PARAM_INT);
		$sql->bindValue(2, $id, PDO::PARAM_INT);
		$sql->bindValue(3, $id, PDO::PARAM_INT);
		$sql->execute(); 
		//$errors = $sql->errorInfo();				
		//var_dump($errors);				
		$i=0;
      $arr =[];
		foreach ($sql as $row)
				        {	    				        
				        $arr[$i][0]=$row[0];
				        $arr[$i][6]=$row[0];
				        $arr[$i][1]=$row[1];
				        $arr[$i][2]=$row[3];
				        if ($row[2]==0.00) $row[2]=$this->getModelBasicPrice($arr[$i][0]);
				        if  (!$row[2])  $row[2]=$this->getModelPrice($arr[$i][0]);
				        $arr[$i][3]=$row[2]." лв.";

                            $arr[$i][7]= number_format(round($row[2] / 1.95583, 2),2, '.', '') ."  €";
				        
				        $url=$row[4];
				        //echo ($url);
				        //$url=urlencode($url);
				       
				        
				        $file_name=$row[5];
				        $arr[$i][5]=$row[6];
				        		        
				        $arr[$i][0]="<a href=\"$url\"><img src=\"items_pic/".$arr[$i][0]."/".$file_name."\" alt=\"$row[1] by $row[3]\" width=\"213\"/></a>";
				        $i++;
				        }				
			  return $arr;      //$arr is multidimesional array  
  }
  
  public function getCatalogByBrand ($id,$start, $lines_per_page ) {
  	$sql = $this->db_obj->prepare("SELECT items.id,
  																				items.name,
  																				items.price,
  																				brands.name,
  																				items.url,
  																				files.file_name,
  																				items.position
  	                               FROM
  	                                     items, brands, files
  	                               WHERE
  	                                     items.brand=brands.id
  	                                 AND items.unvisible = '0'
  	                                 AND files.application='miniPic'
  	                                 AND items.id=files.id_items
  	                                 AND (items.brand= ?)
  	                                 ORDER BY  if (items.position='' or items.position is null,1,0), items.position   LIMIT $start, $lines_per_page"); 
  	                                    	 	 	
		$sql->bindValue(1, $id, PDO::PARAM_INT);
		$sql->execute(); 
		//$errors = $sql->errorInfo();				
		//var_dump($errors);				
		$i=0;
      $arr=[];
		foreach ($sql as $row)
				        {	    				        
				        $arr[$i][0]=$row[0];
				        $arr[$i][6]=$row[0];
				        $arr[$i][1]=$row[1];
				        $arr[$i][2]=$row[3];
				        if ($row[2]==0.00) $row[2]=$this->getModelBasicPrice($arr[$i][0]);
				        if  (!$row[2])  $row[2]=$this->getModelPrice($arr[$i][0]);
				        $arr[$i][3]=$row[2]." лв.";
				        
				        $url=$row[4];
				        //echo ($url);
				        //$url=urlencode($url);
				       
				        
				        $file_name=$row[5];
				        $arr[$i][5]=$row[6];
				        		        
				        $arr[$i][0]="<a href=\"$url\"><img src=\"items_pic/".$arr[$i][0]."/".$file_name."\" alt=\"$row[1] by $row[3]\" width=\"213\"/></a>";
				        $i++;
				        }				
			  return $arr;      //$arr is multidimesional array  
  }
  
  public function getCatalogNew ($start, $lines_per_page ) {
  	$time = mktime (date("G"),date("i"),date("s"),date("m"),date("d")-120,date("Y"));
  	$time = date("Y.m.d G:i:s", $time);
  	
  	$sql = $this->db_obj->prepare("SELECT items.id,
  																				items.name,
  																				items.price,
  																				brands.name,
  																				items.url,
  																				files.file_name,
  																				items.position
  	                               FROM
  	                                     items, brands, files
  	                               WHERE
  	                                     items.brand=brands.id
  	                                 AND items.unvisible = '0'
  	                                 AND files.application='miniPic'
  	                                 AND items.id=files.id_items
  	                                 AND (items.time> ?)
  	                                 ORDER BY  items.id DESC   LIMIT $start, $lines_per_page");
  	                                    	 	 	
		$sql->bindValue(1, $time, PDO::PARAM_STR);
		$sql->execute(); 
		//$errors = $sql->errorInfo();				
		//var_dump($errors);				
		$i=0;
		foreach ($sql as $row)
				        {	    				        
				        $arr[$i][0]=$row[0];
				        $arr[$i][6]=$row[0];
				        $arr[$i][1]=$row[1];
				        $arr[$i][2]=$row[3];
				        if ($row[2]==0.00) $row[2]=$this->getModelBasicPrice($arr[$i][0]);
				        if  (!$row[2])  $row[2]=$this->getModelPrice($arr[$i][0]);
				        $arr[$i][3]=$row[2]." лв.";

                        $arr[$i][4]=number_format(round($row[2] / 1.95583, 2),2, '.', '')." €";
				        
				        $url=$row[4];
				        //echo ($url);
				        //$url=urlencode($url);
				       
				        
				        $file_name=$row[5];
				        $arr[$i][5]=$row[6];
				        		        
				        $arr[$i][0]="<a href=\"$url\"><img src=\"items_pic/".$arr[$i][0]."/".$file_name."\" alt=\"$row[1] by $row[3]\" width=\"213\"/></a>";
				        $i++;
				        }				
			  return $arr;      //$arr is multidimesional array  
  }
    
  public function getBestsellersItem () {    	 	 	  	 	 	
  	 	 	$sql = $this->db_obj->query("SELECT items.id,
  	 	 																			items.name,
  	 	 																			items.price,
  	 	 																			brands.name,
  	 	 																			items.url,
  	 	 																			files.file_name
  	 	 	                             FROM items, brands, files
  	 	 	                             WHERE items.bestsellers =1
  	 	 	                              AND items.unvisible = '0'
  	 	 	                              AND items.brand=brands.id
  	 	 	                              AND files.application='miniPic'
  	                                  AND items.id=files.id_items
  	                                 ORDER by id DESC LIMIT 9");    	 	 	
				//$errors = $sql->errorInfo();
				//var_dump($errors);
				
				$i=0;
				foreach ($sql as $row)
				        {	    				        
				        $arr[$i][1]=mb_substr($row[1],0,55,'UTF-8');
				        $arr[$i][2]=$row[3];
				        $arr[$i][3]=$row[2]." лв.";

                            $arr[$i][6]= number_format(round($row[2] / 1.95583, 2),2, '.', '') ."  €";
				        $url=$row[4];
				        $file_name=$row[5];
				        			        
				        $arr[$i][0]="<a href=\"$url\"><img src=\"items_pic/".$row[0]."/".$file_name."\" alt=\"$row[1] by $row[3]\" width=\"213\"/></a>";
				        $i++;
				        }				
			  return $arr;      //$arr is multidimesional array     
  }
  
  public function getItemMainPic ($id)
	  {
          $file_name = null;
          $sql = $this->db_obj->prepare("SELECT file_name  FROM files WHERE id_items = ? AND application='mainPic'");
		 	$sql->bindValue(1, $id, PDO::PARAM_INT);
     	$sql->execute();
     	//$errors = $sql->errorInfo();
			//var_dump($errors);    	 	 						
					
					foreach ($sql as $row)
					        {	    				        				        
					        $file_name=$row[0];
					        }	
					        			
			 if ($file_name=="") return false;
			 else return $file_name;		  	 		   
	  
	  }
	
	  
  
  public function getItemMiniPic ($id)
	  {	 	  	
			$sql = $this->db_obj->prepare("SELECT file_name  FROM files WHERE id_items = ? AND application='miniPic'");
		 	$sql->bindValue(1, $id, PDO::PARAM_INT);
     	$sql->execute();
     	//$errors = $sql->errorInfo();
			//var_dump($errors);    	 	 						
					
					foreach ($sql as $row)
					        {	    				        				        
					        $file_name=$row[0];
					        }	
					        			
			 if ($file_name=="") return false;
			 else return $file_name;		  	 		   
	  }
	  
	 public function getItemPic ($id)
	  {	 	  	
			$sql = $this->db_obj->prepare("SELECT id, file_name  FROM files WHERE id_items = ? AND application='pic' ORDER BY id");
		 	$sql->bindValue(1, $id, PDO::PARAM_INT);
     	$sql->execute();
          $file_name = [];
     	//$errors = $sql->errorInfo();
			//var_dump($errors);    	 	 						
					
					$i=0;
					foreach ($sql as $row)
					        {
					        $file_name['id'][$i]=$row[0];
					        $file_name['name'][$i]=$row[1];
					        $i++;
					        }

          return $file_name ?: false;
	  }  
  
  
  private function buildURL ($name)
  {
  	$url=str_replace(" ", "-", $name); // празните интервали се заместват с тирета
  	$url=str_replace("+", "-", $url); // плюсовете се заместват с тирета
  	$url=str_replace("/", "-", $url); // наклонена на дясно се замества с тирета
  	$url=str_replace('"', "", $url); // махат се двойните кавички
  	$url=str_replace("'", "", $url); // махат се единичните кавички
  	$url=str_replace("&", "-", $url); // махат се &
  	$url=str_replace("?", "", $url); // махат се ?
  	// ако горните символи не се махат не може да се направи работещт URL 
  	return $url;
  }
  
  public $insert_err;
  
  
  public function insertNewItemsBasicInfo ($name, $code, $description, $category, $stage2, $stage3, $brand, $price, $number, $text, $special_name, $suggestion) 
  	{    	 	 	  	 	 	
  	 if ($stage2=="") $stage2=0;
  	 if ($stage3=="") $stage3=0; // За да не се записва NULL в базата данни. Когато една стока няма подкатегория то в съответната колона се записва 0
  	 
  	 $date_now=date("Y-m-d G:i:s");
  	 $url=$this->buildURL ($name);
  	 $price=str_replace(",",".",$price);
		 $sql= "INSERT INTO items (name, code, description, category, subcategory, thirdcategory, brand, price, ready, text,  special_name, recommended, time, url) 
			                    VALUES (:name, :code, :description, :category, :stage2, :stage3, :brand, :price, :number, :text, :special_name, :suggestion, :date_now, :url)";
			  $q = $this->db_obj -> prepare($sql);
			  
			  $result=$q -> execute (array (
															  ':name'=>$name,
																':code'=>$code,
																':description'=>$description,
																':category'=>$category,
																':stage2'=>$stage2,
																':stage3'=>$stage3,
																':brand'=>$brand,
																':price'=>$price,
																':number'=>$number,
																':text'=>$text,
																':special_name'=>$special_name,
																':suggestion'=>$suggestion,
																':date_now'=>$date_now,
																':url'=>$url 
				                      ));
				     //$errors = $q->errorInfo();
				     //var_dump ($errors);
				     
				     if ($result)
				     {
				     	$id=$this->db_obj->lastInsertId('id');
				     	if($this->createItemFileStorage ($id))
				     	{
				     		return $id;
				     	}
				     	else
				     	{
				     		$this->insert_err="<p>Информацията за стоката е записана. Неуспешно създаване на хранилище за файлове.</p>";
				     		return (false);
				     	}
				     }
				     else
				     {
				     	 return (false);
				     }		
    }
  
  
  private function createItemFileStorage ($id)
	  {
	   if (mkdir("../items_pic/$id") and mkdir("../items_files/$id")) return true;

	    //else return false ;
	    return true; 	
	  }
	  
	public function insertNewItemsMiniPic ($id, $temp_name, $real_name)
	  {	  	
		  if (move_uploaded_file($temp_name, "../items_pic/$id/".$real_name))
		  {
		  $date_now=date("Y-m-d G:i:s");
  	 // $url=str_replace(" ", "-", $name);
		  $sql= "INSERT INTO files (id_items, application, file_name, time) 
			                    VALUES (:id_items, :application, :file_name, :time)";
			  $q = $this->db_obj -> prepare($sql);
			  
			  $result=$q -> execute (array (
															  ':id_items'=>$id,
																':application'=>'miniPic',
																':file_name'=>$real_name,
																':time'=>$date_now
				                      ));
				     //$errors = $q->errorInfo();
				     //var_dump ($errors);
		   if ($result) return true;
		   else return false;
		  }
		  else return false;		  
	  }
	
	public function insertNewItemsMainPic ($id, $temp_name, $real_name)
	  {	  	
		  if (move_uploaded_file($temp_name, "../items_pic/$id/".$real_name))
		  {
		  $date_now=date("Y-m-d G:i:s");
  	  
		  $sql= "INSERT INTO files (id_items, application, file_name, time) 
			                    VALUES (:id_items, :application, :file_name, :time)";
			  $q = $this->db_obj -> prepare($sql);
			  
			  $result=$q -> execute (array (
															  ':id_items'=>$id,
																':application'=>'mainPic',
																':file_name'=>$real_name,
																':time'=>$date_now
				                      ));
		   if ($result) return true;
		   else return false;
		  }
		  else return false;		  
	  }
	
	public function insertNewItemsSpecial ($id, $temp_name, $real_name, $text)
	  {	  	
		  $sql= "UPDATE items SET special_name=:special_name WHERE id=:id"; 
			$q = $this->db_obj -> prepare($sql);
			$result1=$q -> execute (array (
															  ':special_name'=>$text,
																':id'=>$id																
				                      ));
			//$errors = $q->errorInfo();
			// var_dump($errors);
		  
		  if (move_uploaded_file($temp_name, "../items_pic/$id/".$real_name)and $result1)
		  {		  	
		  $date_now=date("Y-m-d G:i:s");
  	  $url=str_replace(" ", "-", $name);
		  $sql= "INSERT INTO files (id_items, application, file_name, time) 
			                    VALUES (:id_items, :application, :file_name, :time)";
			  $q = $this->db_obj -> prepare($sql);
			  
			  $result=$q -> execute (array (
															  ':id_items'=>$id,
																':application'=>'specialPic',
																':file_name'=>$real_name,
																':time'=>$date_now
				                      ));
		   if ($result) return true;
		   else return false;
		  }
		  else return false;		  
	  }  
	
	
	public function insertNewItemsVideo ($id, $arr)
	  {

          $number_elements = is_array($arr) ? count($arr) : 0;
			 for ($i=0;$i<$number_elements;$i=$i+1) 
			 {
			 	if ($arr[$i]=="") continue; //Празно input поле за видео
			 	
			 	$date_now=date("Y-m-d G:i:s");
  	    $sql= "INSERT INTO video (id_items, application, file_name, time) 
			                    VALUES (:id_items, :application, :file_name, :time)";
			  $q = $this->db_obj -> prepare($sql);
			  
			  $result=$q -> execute (array (
															  ':id_items'=>$id,
																':application'=>'item',
																':file_name'=>$arr[$i],
																':time'=>$date_now
				                      ));
			 	
			  
			 }
		 return true;
		   
	  }
	  
	public function insertNewItemsModels ($id, $name, $color1, $color2, $code_basic, $price_basic, $instock, $pic_name)
	  {	   
	  	 
		   $date_now=date("Y-m-d G:i:s");
  	   $sql= "INSERT INTO items_models_basic (id_items, name, code, price, instock, color1, color2,  pic_name, time) 
			                    VALUES (:id_items, :name, :code, :price, :instock, :color1, :color2,  :pic_name, :time)";
			  $q = $this->db_obj -> prepare($sql);
			  
			  $result=$q -> execute (array (
															  ':id_items'=>$id,
																':name'=>$name,
																':code'=>$code_basic,
																':price'=>$price_basic,
																':instock'=>$instock,
																':color1'=>$color1,
																':color2'=>$color2,
																':pic_name'=>$pic_name,
																':time'=>$date_now,
																
				                      ));
		 return true;
		   
	  }
	
	public function insertNewItemsDoc ($id, $temp_name, $real_name, $text)
	  {	  	
		  
		  $sql= "UPDATE items SET add_file=:add_file WHERE id=:id"; 
			$q = $this->db_obj -> prepare($sql);
			$result1=$q -> execute (array (
															  ':add_file'=>$text,
																':id'=>$id																
				                      ));
			//$errors = $q->errorInfo();
			// var_dump($errors);
		  
		  if (move_uploaded_file($temp_name, "../items_files/$id/".$real_name) and $result1)
		  {
		  $date_now=date("Y-m-d G:i:s");
  	  
		  $sql= "INSERT INTO files (id_items, application, file_name, time) 
			                    VALUES (:id_items, :application, :file_name, :time)";
			  $q = $this->db_obj -> prepare($sql);
			  
			  $result=$q -> execute (array (
															  ':id_items'=>$id,
																':application'=>'doc',
																':file_name'=>$real_name,
																':time'=>$date_now
				                      ));
		   if ($result) return true;
		   else return false;
		  }
		  else return false;		  
	  }          
	
	
	public $file_err;
	public function insertNewItemsPic ($id, $temp_name, $real_name)
	  {	  	
		
		  		  
		  if (move_uploaded_file($temp_name, "../items_pic/$id/".$real_name))
		  {
		  $date_now=date("Y-m-d G:i:s");
		  $sql= "INSERT INTO files (id_items, application, file_name, time) 
			                    VALUES (:id_items, :application, :file_name, :time)";
			  $q = $this->db_obj -> prepare($sql);
			  
			  $result=$q -> execute (array (
															  ':id_items'=>$id,
																':application'=>'pic',
																':file_name'=>$real_name,
																':time'=>$date_now
				                      ));
		   if (!$result) $this->file_err="<p>Грешка при запис в БД на файл $real_name[$i]</p>";
		  }
		  else $this->file_err="<p>Грешка при запис на файл $real_name[$i] на сървъра</p>";
		
		 return true;		  
	  }
	
	public function avoidSameName ($id, $name)
	  {	  	
		 
		 $sql = $this->db_obj->query("SELECT id FROM files WHERE file_name = '$name' AND id_items=$id");    	 	 	
		 //$errors = $sql->errorInfo();
		 //var_dump($errors);
				$result="";				
				foreach ($sql as $row)
				        {	    				        				        
				        $result=$row[0];				        
				        }				
		 if ($result=="") return true;
		 else return false;	  
		  		  		  	  
	  }
	  
	 public function findItemByCodeOrName ($search_string)
	  {	  	
		 
		 $sql = $this->db_obj->prepare("SELECT items.id, 
		                                       items.code, 
		                                       items.name, 
		                                       items.time, 
		                                       files.file_name, 
		                                       items.url,
		                                       items.category,
		                                       items.subcategory,
		                                       items.thirdcategory  
		                                       FROM items, files WHERE (items.name LIKE ? OR items.code LIKE ?) AND items.id=files.id_items AND files.application='miniPic'");
		 $sql->bindValue(1, "%$search_string%", PDO::PARAM_STR);
		 $sql->bindValue(2, "%$search_string%", PDO::PARAM_STR);
     $sql->execute();    	 	 	
		 return $sql;
	  }
	  
	 public function deleteItem ($item_id)
	  {	  	
		 $temp=$this->deleteItemBasic($item_id); 
     if ($temp) // If delete basic info then delete everyting else
     {
     	$this->deleteItemVideo($item_id);
     	$this->deleteItemDBFiles($item_id);
     	$this->deleteItemOSFiles($item_id);
     	$this->deleteItemModels($item_id);
      return true; // It does not matter whether  delete video, files and models if deleteItemBasic return true - item is delete
     }
     else
     {
     	return false ;
     }	
	  } 
	  
	 private function deleteItemModels ($item_id)
	  {
          $date_now=date("Y-m-d G:i:s");
	  	// delete (hide) model  моделите не се изтриват, само се скриват в базата данни - евентуално ако има купени продукти от този модел исторически да се зане за какво става въпрос
			$sql= "UPDATE items_models_basic SET unvisible=:unvisible, updatetime=:date_now  WHERE id_items=:item"; 
			$q = $this->db_obj-> prepare($sql);			  
			$result=$q -> execute (array (
																		  ':unvisible'=>1,
																			':date_now'=>$date_now,
																			':item'=>$item_id
							                      ));	
			
			$date_now=date("Y-m-d G:i:s");
			$sql1= "UPDATE items_models SET unvisible=:unvisible, update_time=:date_now  WHERE id_items=:item"; 
			$q1 = $this->db_obj-> prepare($sql1);			  
			$result1=$q1 -> execute (array (
																		  ':unvisible'=>1,
																			':date_now'=>$date_now,
																			':item'=>$item_id
							                      ));
		  
		  				                      
	  	
	  return true;	
	  }  
	 
	 private function deleteItemVideo ($item_id)
	  {
	  // Delete video for this items	
    $sql = $this->db_obj->prepare("DELETE FROM video WHERE id_items=?");
    $sql->bindValue(1, $item_id, PDO::PARAM_INT);
    $sql->execute();    	 	 	
		return $sql;				  		
	  }
	  
	 private function deleteItemOSFiles ($item_id)
	  {
	  // Delete all items from OS for this items	
    //if (is_dir('../items_pic/$item_id')) {rmdir ('../items_pic/$item_id');}
    //if (is_dir('../items_files/$item_id')) {rmdir ('../items_files/$item_id');}
    
    $dirPath = "../items_pic/$item_id";
    $this->deleteDir($dirPath);
    $dirPath1 = "../items_files/$item_id";
    $this->deleteDir($dirPath1);			  		
	  }
	 
	 private function deleteItemDBFiles ($item_id) //delete all files from OS 
	  {
	  // Delete items for this items	
    $sql = $this->db_obj->prepare("DELETE FROM files WHERE id_items=?");
    $sql->bindValue(1, $item_id, PDO::PARAM_INT);
    $sql->execute();    	 	 	
		return $sql;				  		
	  }  
	  
	  
	 
	  
	 private function deleteItemBasic ($item_id)
	  {
	  // Delete basic info for this items
	  $date_now=date("Y-m-d G:i:s");
	  $query_string="UPDATE items SET unvisible='1', update_time=\"$date_now\" WHERE id = ?";	
	  $sql = $this->db_obj->prepare($query_string);   	 	 	
    $sql->bindValue(1, $item_id, PDO::PARAM_INT);
    $sql->execute();    	 	 	
		return $sql;				  		
	  }
	 
	 public static function deleteDir($dirPath) {
    if (! is_dir($dirPath)) {
        // throw new InvalidArgumentException("$dirPath must be a directory");
        return;
    }
    if (substr($dirPath, strlen($dirPath) - 1, 1) != '/') {
        $dirPath .= '/';
    }
    $files = glob($dirPath . '*', GLOB_MARK);
    foreach ($files as $file) {
        if (is_dir($file)) {
            self::deleteDir($file);
        } else {
            unlink($file);
        }
    }
    rmdir($dirPath);
   }   
   
   public function getBasicInfoItemByID ($id) {   
   $sql = $this->db_obj->prepare("SELECT *  FROM items WHERE id=?");
   $sql->bindValue(1, $id, PDO::PARAM_INT);
   $sql->execute();
   
		   if (!$sql->rowCount() == 0) 
		   {
		            while ($results = $sql->fetch()) {
		            $basic['name']=$results[1];
		            $basic['code']=$results[2];
				        $basic['description']=$results[3];
				        $basic['category']=$results[4];
				        $basic['subcategory']=$results[5];
				        $basic['thirdcategory']=$results[6];
				        $basic['brand']=$results[7];
				        $basic['price']=$results[8];
				        $basic['ready']=$results[9];
				        $basic['text']=$results[10];
				        $basic['add_file']=$results[11];
				        $basic['special_name']=$results[12];
				        $basic['recommended']=$results[15];
				        $basic['bestsellers']=$results[16];
				        				        
		            }
		           return $basic;		
		   } 
		   else 
		   {
		            return false;	
		   }
       	 	 		
   }
   
   public function getItemModels ($id) {   
   $sql = $this->db_obj->prepare("SELECT *  FROM items_models_basic WHERE id_items=? AND unvisible!=1 ORDER BY instock DESC");
   $sql->bindValue(1, $id, PDO::PARAM_INT);
   $sql->execute();
   
		   $i=0;
		   if (!$sql->rowCount() == 0) 
		   {
		            while ($results = $sql->fetch()) {
		            $model[$i]['id']=$results[0];
		            $model[$i]['name']=$results[2];
		            $model[$i]['code']=$results[3];
		            $model[$i]['price']=$results[4];
		            $model[$i]['instock']=$results[5];
		            $model[$i]['color1']=$results[6];
				        $model[$i]['color2']=$results[7];
				        $model[$i]['pic_name']=$results[8];
				        
				        				        
				        $i++;				        
		            }
		           return $model;		
		   } 
		   else 
		   {
		            return false;	
		   }
       	 	 		
   }
   
   
   public function getItemModelsSecond ($id) {
       $model = [ 'id' => [], 'code' => [], 'size' => [], 'price' => [], 'instock' => [] ];
   $sql = $this->db_obj->prepare("SELECT *  FROM items_models WHERE id_model=? AND unvisible!=1 ORDER BY instock DESC");
   $sql->bindValue(1, $id, PDO::PARAM_INT);
   $sql->execute();
   
		   $i=0;
		   if (!$sql->rowCount() == 0) 
		   {
		            while ($results = $sql->fetch()) {
		            $model['id'][$i]=$results[0];
		            $model['code'][$i]=$results[3];
				        $model['size'][$i]=$results[4];
				        $model['price'][$i]=$results[5];
				        $model['instock'][$i]=$results[6];
				        				        
				        $i++;				        
		            }

		   }
       return $model;

   }
   
   
    /**
     * All visible buyable variants of a product from item_variants. Buyable rows are the rows with
     * is_model = 0 (a simple product, or a size of a model) and the model rows with only_model = 1
     * (a model without sizes, which carries its own code, price and stock).
     * model_id is the id of the model row (for a model without sizes it is the row itself) or null for a
     * simple product; name and picture of a size come from its model row.
     *
     * @return list<array{id: int, model_id: ?int, name: string, code: string, size: ?string,
     *     price: float, instock: int, pic_name: ?string, is_default: int}>
     */
    public function getItemVariants_CC(int $itemId): array
    {
        $sql = $this->db_obj->prepare(
            'SELECT v.id, IF(v.only_model = 1, v.id, v.model_id) AS model_id, COALESCE(m.name, v.name) AS name,
                    v.code, v.size, v.price, v.instock,
                    COALESCE(m.pic_name, v.pic_name) AS pic_name, v.is_default
             FROM item_variants v
             LEFT JOIN item_variants m ON m.id = v.model_id AND m.is_model = 1 AND m.unvisible = 0
             WHERE v.item_id = :item_id AND v.unvisible = 0 AND (v.is_model = 0 OR v.only_model = 1)
             ORDER BY COALESCE(v.model_id, v.id), v.id'
        );
        $sql->bindValue(':item_id', $itemId, PDO::PARAM_INT);
        $sql->execute();

        $variants = [];
        while ($row = $sql->fetch(PDO::FETCH_ASSOC)) {
            $variants[] = [
                'id'             => (int)$row['id'],
                'model_id'       => $row['model_id'] !== null ? (int)$row['model_id'] : null,
                'name'           => (string)$row['name'],
                'code'           => (string)$row['code'],
                'size'           => $row['size'] !== null && $row['size'] !== '' ? (string)$row['size'] : null,
                'price'          => (float)$row['price'],
                'instock'        => (int)$row['instock'],
                'pic_name'       => $row['pic_name'] !== null && $row['pic_name'] !== '' ? (string)$row['pic_name'] : null,
                'is_default'     => (int)$row['is_default'],
            ];
        }

        return $variants;
    }

   public function getSpecialPic($id)
   {
   	$sql = $this->db_obj->prepare("SELECT file_name FROM files WHERE id_items = ? AND application='specialPic' ");  
   	$sql->bindValue(1, $id, PDO::PARAM_INT);
    $sql->execute();  	 	 	
		 //$errors = $sql->errorInfo();
		 			
				foreach ($sql as $row)
				        {	    				        				        
				        $result=$row[0];				        
				        }				
		 if ($result=="") return false;
		 else return $result;	
   	
   }
   
   public function getItemFile($id)
   {
   	$sql = $this->db_obj->prepare("SELECT file_name FROM files WHERE id_items = ? AND application='doc' ");  
   	$sql->bindValue(1, $id, PDO::PARAM_INT);
    $sql->execute();  	 	 	
		 //$errors = $sql->errorInfo();
		 			
				foreach ($sql as $row)
				        {	    				        				        
				        $result=$row[0];				        
				        }				
		 if ($result=="") return false;
		 else return $result;	
   	
   }
   
 
   public $update_id;
   public function updateItemsBasicInfo ($name, $code, $description, $category, $stage2, $stage3, $brand, $price, $number, $text,  $suggestion) 
  	{    	 	 	  	 	 	
  	 
  	 if ($stage2=="") $stage2=0;
  	 if ($stage3=="") $stage3=0; // За да не се записва NULL в базата данни. Когато една стока няма подкатегория то в съответната колона се записва 0
  	 
  	 $date_now=date("Y-m-d G:i:s");
  	 $url=$this->buildURL ($name);
  	 $price=str_replace(",",".",$price);
		 $sql= "UPDATE items SET name=:name, code=:code, description=:description, category=:category, subcategory=:subcategory, thirdcategory=:thirdcategory, brand=:brand, price=:price, ready=:number, text=:text,  recommended=:suggestion, update_time=:date_now, url=:url  WHERE id=$this->update_id"; 
			  $q = $this->db_obj -> prepare($sql);
			  
			  $result=$q -> execute (array (
															  ':name'=>$name,
																':code'=>$code,
																':description'=>$description,
																':category'=>$category,
																':subcategory'=>$stage2,
																':thirdcategory'=>$stage3,
																':brand'=>$brand,
																':price'=>$price,
																':number'=>$number,
																':text'=>$text,
																
																':suggestion'=>$suggestion,
																':date_now'=>$date_now,
																':url'=>$url 
				                      ));
				     //$errors = $q->errorInfo();
				     //var_dump ($errors);
				     
				     if ($result)
				     {				     	
				     		return true;				     	
				     }
				     else
				     {
				     	 return false;
				     }		
    }
    
    public function updateItemsDeleteSpecialPic  ()
    {
    //find pic name
        $result=null;
    $sql = $this->db_obj->prepare("SELECT file_name FROM files WHERE id_items = ? AND application='specialPic' ");  
   	$sql->bindValue(1, $this->update_id, PDO::PARAM_INT);
    $sql->execute();  	 	 	
		//$errors = $sql->errorInfo();
		 			
				foreach ($sql as $row)
				        {	    				        				        
				        $result=$row[0];				        
				        }				
		 	 if ($result===null) return false;
			 else 
			 {															
		    $sql = $this->db_obj->prepare("UPDATE items SET special_name='' WHERE id = ?");  
		   	$sql->bindValue(1, $this->update_id, PDO::PARAM_INT);
		    $sql->execute();  	 	 	
				//$errors = $sql->errorInfo();
		     // Delete special pic items	
		    $sql1 = $this->db_obj->prepare("DELETE FROM files WHERE id_items= ? AND application='specialPic'");
		    $sql1->bindValue(1, $this->update_id, PDO::PARAM_INT);
		    $sql1->execute();    	 	 	  
				  if ($sql1) 
				  {
				  	$filePath = "../items_pic/$this->update_id/$result";
				  	unlink($filePath);
				  	return true;
				  }
				  else
				  {
				  	return false;
				  }	  
	     }
    }
    
    
    
    
    public function updateItemsSpecial ($id, $temp_name, $real_name, $text)
	  {	  	
		  $this-> updateItemsDeleteSpecialPic (); // Махат се преди това съществуващи файлове свързани с специалната стока
		  
		  $sql= "UPDATE items SET special_name=:special_name WHERE id=:id"; 
			$q = $this->db_obj -> prepare($sql);
			$result1=$q -> execute (array (
															  ':special_name'=>$text,
																':id'=>$id																
				                      ));
			//$errors = $q->errorInfo();
			// var_dump($errors);
		  
		  if (move_uploaded_file($temp_name, "../items_pic/$id/".$real_name)and $result1)
		  {		  	
		  $date_now=date("Y-m-d G:i:s");
  	  //$url=str_replace(" ", "-", $name);
		  $sql= "INSERT INTO files (id_items, application, file_name, time) 
			                    VALUES (:id_items, :application, :file_name, :time)";
			  $q = $this->db_obj -> prepare($sql);
			  
			  $result=$q -> execute (array (
															  ':id_items'=>$id,
																':application'=>'specialPic',
																':file_name'=>$real_name,
																':time'=>$date_now
				                      ));
		   if ($result) return true;
		   else return false;
		  }
		  else return false;		  
	  }
    
       
	  public function avoidSameNamebyType ($id, $name, $type)  // Проверява за дадена стока дали има файл със същото име
	  {	  	
		 
		 $sql = $this->db_obj->query("SELECT id FROM files WHERE file_name = '$name' AND id_items=$id");    	 	 	
		 //$errors = $sql->errorInfo();
		 //var_dump($errors);
				$result="";				
				foreach ($sql as $row)
				        {	    				        				        
				        $result=$row[0];				        
				        }				
		 if ($result=="") return true;
		 else return false;	  
		  		  		  	  
	  }
	  
	  public function updateItemsDeleteFile ()
    {
    //find if doc exist
    $sql = $this->db_obj->prepare("SELECT file_name FROM files WHERE id_items = ? AND application='doc' ");  
   	$sql->bindValue(1, $this->update_id, PDO::PARAM_INT);
    $sql->execute();  	 	 	
		//$errors = $sql->errorInfo();
        $result="";
				foreach ($sql as $row)
				        {	    				        				        
				        $result=$row[0];				        
				        }				
		 	 if ($result=="") return false;
			 else 
			 {															
		    $sql = $this->db_obj->prepare("UPDATE items SET add_file='' WHERE id = ?");  
		   	$sql->bindValue(1, $this->update_id, PDO::PARAM_INT);
		    $sql->execute();  	 	 	
				//$errors = $sql->errorInfo();
		     // Delete special pic items	
		    $sql1 = $this->db_obj->prepare("DELETE FROM files WHERE id_items= ? AND application='doc'");
		    $sql1->bindValue(1, $this->update_id, PDO::PARAM_INT);
		    $sql1->execute();    	 	 	  
				  if ($sql1) 
				  {
				  	$filePath = "../items_files/$this->update_id/$result";
				  	unlink($filePath);
				  	return true;
				  }
				  else
				  {
				  	return false;
				  }	  
	     }
    }
    
    public function updateItemsFile ($id, $temp_name, $real_name, $text)
	  {	  	
		  $this-> updateItemsDeleteFile (); // Махат се преди това съществуващи файлове свързани с файл към стока
		  
		  $sql= "UPDATE items SET add_file=:add_file WHERE id=:id"; 
			$q = $this->db_obj -> prepare($sql);
			$result1=$q -> execute (array (
															  ':add_file'=>$text,
																':id'=>$id																
				                      ));
			//$errors = $q->errorInfo();
			// var_dump($errors);
		  if (!file_exists("../items_files/$id/")) mkdir("../items_files/$id");
		  if (move_uploaded_file($temp_name, "../items_files/$id/".$real_name)and $result1)
		  {		  	
		  $date_now=date("Y-m-d G:i:s");
  	//  $url=str_replace(" ", "-", $name);
		  $sql= "INSERT INTO files (id_items, application, file_name, time) 
			                    VALUES (:id_items, :application, :file_name, :time)";
			  $q = $this->db_obj -> prepare($sql);
			  
			  $result=$q -> execute (array (
															  ':id_items'=>$id,
																':application'=>'doc',
																':file_name'=>$real_name,
																':time'=>$date_now
				                      ));
		   if ($result) return true;
		   else return false;
		  }
		  else return false;		  
	  }
	  
	  private function deleteModelsByModelId ($model_id)
	  {
	  	// delete (hide) model  моделите не се изтриват, само се скриват в базата данни - евентуално ако има купени продукти от този модел исторически да се зане за какво става въпрос
			$date_now=date("Y-m-d G:i:s");
			$sql1= "UPDATE items_models SET unvisible=:unvisible, update_time=:date_now  WHERE id_model=:model_id"; 
			$q1 = $this->db_obj-> prepare($sql1);			  
			$result1=$q1 -> execute (array (
																		  ':unvisible'=>1,
																			':date_now'=>$date_now,
																			':model_id'=>$model_id
							                      ));
	  	
	  return true;	
	  }
	  
	  public function updateItemsModels ($main_id, $id, $name, $color1, $color2, $code_basic, $price_basic, $instock,  $pic_name, $sub_code, $size, $price_sub, $number_sub)
	  {	   
	  	  $date_now=date("Y-m-d G:i:s");
		    $sql1= "UPDATE items_models_basic SET name=:name, code=:code, price=:price, instock=:instock, color1=:color1, color2=:color2, pic_name=:pic_name, updatetime=:updatetime  WHERE id=:model_id"; 
			  $q1 = $this->db_obj -> prepare($sql1);			  
			  $result1=$q1 -> execute (array (
															  ':name'=>$name,
															  ':code'=>$code_basic,
																':price'=>$price_basic,
																':instock'=>$instock,
																':color1'=>$color1,
																':color2'=>$color2,
																':pic_name'=>$pic_name,
																':model_id'=>$id,
																':updatetime'=>$date_now
				                      ));
		   
		   // тук не проверяваме стойностите ако кода, цената или бройката са празни не правим запис.
		   $number_elements=count($sub_code);
		   
		   	
		   $this->deleteModelsByModelId ($id); //Първо скриваме всички налични редове за този модел и след това insert.	Така не се позволява върху активна някога цена или код да се прави промяна. Ако има покупка винаги се знае тази покупка за времето си колко е имала	   
			 
			 for ($i=0;$i<$number_elements;$i=$i+1) 
			 {
			 	
			 	if ($sub_code[$i]=="" or $price_sub[$i]=="" or $number_sub[$i]=="" or $size[$i]=="") continue; 
			 	$price_sub[$i]=str_replace(",",".",$price_sub[$i]);
			 	
			 	
  	    $sql= "INSERT INTO items_models (id_items, id_model, code, size, price, instock, time) 
			                    VALUES (:id_items, :id_model, :code, :size, :price, :instock, :time)";
			  $q = $this->db_obj -> prepare($sql);
			  
			  $result=$q -> execute (array (
															  ':id_items'=>$main_id,
															  ':id_model'=>$id,
																':code'=>$sub_code[$i],
																':size'=>$size[$i],
																':price'=>$price_sub[$i],
																':instock'=>$number_sub[$i],
																':time'=>$date_now
				                      ));
			 
			 	
			 }
		 return true;
		   
	  }
	  
	  public function getItemVideo ($id)
	  {
          $video=[];
	      $query= "SELECT id, file_name  FROM video WHERE id_items = $id";
	  	 //echo ($query);
	  	 $sql = $this->db_obj->query($query);    	 	 	
			 //$errors = $sql->errorInfo();
			 //var_dump($errors);
					
					$i=0;
					foreach ($sql as $row)
					        {	    				        				        
					        $video['id'][$i]=$row[0];
					        $video['name'][$i]=$row[1];
					        $i++;
					        }	
					        			
			 if (isset($video)) return false;
			 else return $video;		  	 		   
	  }
	  
	  public function deleteItemMiniPic ($id_items)
	  {
	  //find pic name
    $sql = $this->db_obj->prepare("SELECT file_name FROM files WHERE id_items = ? AND application='miniPic' ");  
   	$sql->bindValue(1, $id_items, PDO::PARAM_INT);
    $sql->execute();  	 	 	
		//$errors = $sql->errorInfo();
		 			
				foreach ($sql as $row)
				        {	    				        				        
				        $result=$row[0];				        
				        }				
		 	 if ($result=="") return false;
			 else 
			 {	
		  	  $sql1 = $this->db_obj->prepare("DELETE FROM files WHERE id_items= ? AND application='miniPic'");
			    $sql1->bindValue(1, $id_items, PDO::PARAM_INT);
			    $sql1->execute();    	 	 	  
					  if ($sql1) 
					  {
					  	$filePath = "../items_pic/$id_items/$result";
					  	unlink($filePath);
					  	return true;
					  }
					  else
					  {
					  	return false;
					  }
			 }	
	  }
	  
	  public function updateItemMiniPic ($id, $temp_name, $real_name)
	  {	  	
		  if ($this->deleteItemMiniPic ($id))
		  {
				 if ($this->insertNewItemsMiniPic ($id, $temp_name, $real_name)) return true;
				 else return false;   
	    }
	     else return false; 
	  }
	  
	   public function deleteItemMainPic ($id_items)
	  {
	  //find pic name
    $sql = $this->db_obj->prepare("SELECT file_name FROM files WHERE id_items = ? AND application='mainPic' ");  
   	$sql->bindValue(1, $id_items, PDO::PARAM_INT);
    $sql->execute();  	 	 	
		//$errors = $sql->errorInfo();
		 			
				foreach ($sql as $row)
				        {	    				        				        
				        $result=$row[0];				        
				        }				
		 	 if ($result=="") return false;
			 else 
			 {	
		  	  $sql1 = $this->db_obj->prepare("DELETE FROM files WHERE id_items= ? AND application='mainPic'");
			    $sql1->bindValue(1, $id_items, PDO::PARAM_INT);
			    $sql1->execute();    	 	 	  
					  if ($sql1) 
					  {
					  	$filePath = "../items_pic/$id_items/$result";
					  	unlink($filePath);
					  	return true;
					  }
					  else
					  {
					  	return false;
					  }
			 }	
	  }
	   public function updateItemMainPic ($id, $temp_name, $real_name)
	  {	  	
		  if ($this->deleteItemMainPic ($id))
		  {
				 if ($this->insertNewItemsMainPic ($id, $temp_name, $real_name)) return true;
				 else return false;   
	    }
	     else return false; 
	  }
	  
	 
	  public function getCount ($id)
	  {
	  	$query_string="SELECT  COUNT(*) 
  	    FROM items WHERE unvisible=0 AND  (category=? OR subcategory=? OR thirdcategory=?)";
  	 	 	$sql = $this->db_obj->prepare($query_string);    	 	 					
				$sql->bindValue(1, $id, PDO::PARAM_INT);
				$sql->bindValue(2, $id, PDO::PARAM_INT);
				$sql->bindValue(3, $id, PDO::PARAM_INT);	 		
		 		$sql->execute(); 
     		//$errors = $sql->errorInfo(); 
				//var_dump($errors);						  
				foreach ($sql as $row)
				        {	    				        
				        $count=$row[0];				        
				        }
				return $count;        
	  }
	  
	  public function getCountBrand ($id)
	  {
	  	$query_string="SELECT  COUNT(*) 
  	    FROM items WHERE brand=? AND unvisible=0";
  	 	 	$sql = $this->db_obj->prepare($query_string);    	 	 					
				$sql->bindValue(1, $id, PDO::PARAM_INT);
				 		
		 		$sql->execute(); 
     		//$errors = $sql->errorInfo(); 
				//var_dump($errors);						  
				foreach ($sql as $row)
				        {	    				        
				        $count=$row[0];				        
				        }
				return $count;        
	  }
	  
	  
	  public function getCountNew ()
	  {
	  	  $time = mktime (date("G"),date("i"),date("s"),date("m"),date("d")-60,date("Y"));
  	    $time = date("Y.m.d G:i:s", $time);
	  	  $query_string="SELECT  COUNT(*) 
  	    FROM items WHERE time > '$time' AND unvisible=0";   	 	 	  	 	 	
  	 	 	$sql = $this->db_obj->prepare($query_string);    	 	 					
				$sql->execute(); 
     		//$errors = $sql->errorInfo(); 
				//var_dump($errors);						  
				foreach ($sql as $row)
				        {	    				        
				        $count=$row[0];				        
				        }
				return $count;        
	  }
	  
	  public function getItemAvailableNum ($id)
	  {
          $count1=0;
          $count2=0;
          $count3=0;
	  	$query_string="SELECT  ready 
  	    FROM items WHERE id=$id AND unvisible!=1";   	 	 	  	 	 	
  	 	 	$sql = $this->db_obj->prepare($query_string);    	 	 					
		 		$sql->execute(); 
     		//$errors = $sql->errorInfo(); 
				//var_dump($errors);						  
				foreach ($sql as $row)
				        {	    				        
				        $count1=$row[0];				        
				        }
				 
				 
				 	$query_string1="SELECT  instock 
	  	    FROM items_models_basic WHERE id_items=$id AND unvisible!=1";   	 	 	  	 	 	
	  	 	 	$sql1 = $this->db_obj->prepare($query_string1);    	 	 					
			 		$sql1->execute(); 
	     		//$errors = $sql->errorInfo(); 
					//var_dump($errors);						  
					foreach ($sql1 as $row1)
					        {	    				        
					        $count2+=$row1[0];				        
					        }
				
				 
				 	
				 	$query_string2="SELECT  instock 
	  	    FROM items_models WHERE id_items=$id AND unvisible!=1";   	 	 	  	 	 	
	  	 	 	$sql2 = $this->db_obj->prepare($query_string2);    	 	 					
			 		$sql2->execute(); 
	     		//$errors = $sql->errorInfo(); 
					//var_dump($errors);						  
					foreach ($sql2 as $row2)
					        {	    				        
					        $count3+=$row2[0];				        
					        }
				      
	  	$count=$count1+$count2+$count3;
	  	if(!$count) $count=0;
	  	return $count;
	  }
	  
	  public function updateItemPosition ($item_id, $position)
	  {
	  	// UPDATE на позицията, на която се визуализра стоката в публичната част
			$sql= "UPDATE items SET position=:position WHERE id=:item"; 
			$q = $this->db_obj-> prepare($sql);			  
			$result=$q -> execute (array (
																		  ':position'=>$position,
																			':item'=>$item_id
							                      ));	
		  	  	
	  return true;	
	  }
	  
	  private function getPosition ($item_id)
	  {
	  	$query_string1="SELECT  position 
	  	    FROM items WHERE id=$item_id";   	 	 	  	 	 	
	  	 	 	$sql1 = $this->db_obj->prepare($query_string1);    	 	 					
			 		$sql1->execute(); 
	     		//$errors = $sql->errorInfo(); 
					//var_dump($errors);						  
					foreach ($sql1 as $row1)
					        {	    				        
					        $position=$row1[0];				        
					        }
			 return ($position);		        
	  }
	  public function updateAllItemsPosition ($item_id, $position, $cat)  // Този метод се вика веднага преди горния updateItemPosition - всички стоки от дадената категрия, които са с позиция равна или по-голяма от подадената позицията им се качва с една нагоре
	  {
	  	$old_position=$this->getPosition ($item_id);
	  	// UPDATE на позицията, на която се визуализра стоката в публичната част
			$sql= "UPDATE items SET position = position+1  WHERE position>=:position AND category=:cat"; 
			$q = $this->db_obj-> prepare($sql);			  
			$result=$q -> execute (array (
																		  ':position'=>$position,
																			':cat'=>$cat
							                      ));	
			$this->updateItemPosition ($item_id, $position);
			
			$sql= "UPDATE items SET position = position-1  WHERE position>:old_position AND category=:cat"; 
			$q = $this->db_obj-> prepare($sql);			  
			$result=$q -> execute (array (
																		  ':old_position'=>$old_position,
																			':cat'=>$cat
							                      ));					                      
		  	  	
	  return true;	
	  }

    // Get related items by price from same category. If not enough, tops up from other categories.
    public function getRelatedItems($currentId, $currentPrice, $category, $limit = 6)
    {
        $lang        = defined('SITE_LANG') ? SITE_LANG : 'en';
        $menuSlugCol = self::langCols_CC()['slug'];
        $related     = [];

        // --- Step 1: Same category, closest price, available (ready > 0) ---
        if (!empty($category)) {
            $query = "SELECT
                    im.id,
                    it.name,
                    it.price,
                    it.url,
                    ABS(it.price - ?) AS price_diff,
                    m.{$menuSlugCol} AS category_name
                  FROM items_main AS im
                  INNER JOIN item_translations AS it
                      ON it.item_id = im.id AND it.lang = '{$lang}'
                  LEFT JOIN menu AS m ON im.category = m.id
                  WHERE im.category = ?
                    AND im.id != ?
                    AND im.unvisible = 0
                    AND it.is_active = 1
                    AND im.ready > 0
                  ORDER BY price_diff ASC
                  LIMIT $limit";

            $sql = $this->db_obj->prepare($query);
            $sql->bindValue(1, $currentPrice, PDO::PARAM_STR);
            $sql->bindValue(2, $category,     PDO::PARAM_STR);
            $sql->bindValue(3, $currentId,    PDO::PARAM_INT);
            $sql->execute();

            foreach ($sql as $row) {
                $related[$row[0]] = [
                    'id'            => $row[0],
                    'name'          => $row[1],
                    'price'         => $row[2],
                    'url'           => $row[3],
                    'pic'           => false,
                    'category_name' => (string)($row[5] ?? ''),
                ];
            }
        }

        // --- Step 2: Top up with random available items from OTHER categories ---
        if (count($related) < $limit) {
            $existing_ids   = array_keys($related);
            $existing_ids[] = $currentId;
            $placeholders   = implode(',', array_fill(0, count($existing_ids), '?'));
            $still_need     = $limit - count($related);

            $query = "SELECT
                    im.id,
                    it.name,
                    it.price,
                    it.url,
                    m.{$menuSlugCol} AS category_name
                  FROM items_main AS im
                  INNER JOIN item_translations AS it
                      ON it.item_id = im.id AND it.lang = '{$lang}'
                  LEFT JOIN menu AS m ON im.category = m.id
                  WHERE im.id NOT IN ($placeholders)
                    AND im.unvisible = 0
                    AND it.is_active = 1
                    AND im.ready > 0
                  ORDER BY RAND()
                  LIMIT $still_need";

            $sql = $this->db_obj->prepare($query);
            foreach ($existing_ids as $i => $eid) {
                $sql->bindValue($i + 1, $eid, PDO::PARAM_INT);
            }
            $sql->execute();

            foreach ($sql as $row) {
                $related[$row[0]] = [
                    'id'            => $row[0],
                    'name'          => $row[1],
                    'price'         => $row[2],
                    'url'           => $row[3],
                    'pic'           => false,
                    'category_name' => (string)($row[4] ?? ''),
                ];
            }
        }

        // --- Step 3: Fetch mini pic for each related item ---
        foreach ($related as &$relItem) {
            $relItem['pic'] = $this->getItemMiniPic($relItem['id']);
        }
        unset($relItem);

        return array_values($related);
    }

    public function getLastItemsByBrand($currentId, $brandId, $limit = 6)
    {
        if (empty($brandId)) return [];

        $lang        = defined('SITE_LANG') ? SITE_LANG : 'en';
        $menuSlugCol = self::langCols_CC()['slug'];

        $query = "SELECT
                im.id,
                it.name,
                it.price,
                it.url,
                m.{$menuSlugCol} AS category_name
              FROM items_main AS im
              INNER JOIN item_translations AS it
                  ON it.item_id = im.id AND it.lang = '{$lang}'
              LEFT JOIN menu AS m ON im.category = m.id
              WHERE im.brand = ?
                AND im.id != ?
                AND im.unvisible = 0
                AND it.is_active = 1
                AND im.ready > 0
              ORDER BY im.id DESC
              LIMIT $limit";

        $sql = $this->db_obj->prepare($query);
        $sql->bindValue(1, $brandId,   PDO::PARAM_INT);
        $sql->bindValue(2, $currentId, PDO::PARAM_INT);
        $sql->execute();

        $items = [];
        foreach ($sql as $row) {
            $items[] = [
                'id'            => $row[0],
                'name'          => $row[1],
                'price'         => $row[2],
                'url'           => $row[3],
                'pic'           => false,
                'category_name' => (string)($row[4] ?? ''),
            ];
        }

        // Fetch mini pic for each item
        foreach ($items as &$it) {
            $it['pic'] = $this->getItemMiniPic($it['id']);
        }
        unset($it);

        return $items;
    }
	 


    /**
     * Get featured/special items for the homepage.
     * Refactored version of getSpecialItem() with clean return array.
     * Returns items that have special_name set and a specialPic file.
     */
    public function getSpecialItem_CC(int $limit = 4): array
    {
        $limit       = (int)$limit;
        $lang        = defined('SITE_LANG') ? SITE_LANG : 'en';
        $menuSlugCol = self::langCols_CC()['slug'];
        $sql = $this->db_obj->prepare(
            "SELECT im.id,
                    it.name,
                    it.price,
                    b.name AS brand_name,
                    it.url,
                    f.file_name,
                    im.ready,
                    m.{$menuSlugCol} AS category_name,
                    im.preorder_date
             FROM items_main AS im
             INNER JOIN item_translations AS it
                 ON it.item_id = im.id AND it.lang = '{$lang}'
             INNER JOIN brands AS b ON im.brand = b.id
             INNER JOIN files AS f
                 ON im.id = f.id_items AND f.application = 'miniPic'
             LEFT JOIN menu AS m ON im.category = m.id
             WHERE it.recommended = 1
               AND im.unvisible = 0
               AND it.is_active = 1
             ORDER BY it.update_time DESC, im.id DESC
             LIMIT {$limit}"
        );
        $sql->execute();
        $items = [];
        foreach ($sql as $row) {
            $items[] = [
                'id'            => $row[0],
                'name'          => $row[1],
                'price'         => (float)$row[2],
                'brand'         => $row[3],
                'url'           => $row[4],
                'pic'           => $row[5],
                'ready'         => (int)$row[6],
                'category_name' => (string)($row[7] ?? ''),
                'preorder_date' => self::activePreorderDate_CC($row[8] ?? null),
            ];
        }
        return $items;
    }

    /**
     * Get newest items for the homepage.
     * Refactored version of getNewItem() with clean return array and 6 items.
     */
    public function getNewItem_CC(int $limit = 6): array
    {
        $limit       = (int)$limit;
        $lang        = defined('SITE_LANG') ? SITE_LANG : 'en';
        $menuSlugCol = self::langCols_CC()['slug'];
        $sql = $this->db_obj->prepare(
            "SELECT im.id,
                    it.name,
                    it.price,
                    b.name AS brand_name,
                    it.url,
                    f.file_name,
                    im.ready,
                    m.{$menuSlugCol} AS category_name,
                    im.preorder_date
             FROM items_main AS im
             INNER JOIN item_translations AS it
                 ON it.item_id = im.id AND it.lang = '{$lang}'
             INNER JOIN brands AS b ON im.brand = b.id
             INNER JOIN files AS f
                 ON im.id = f.id_items AND f.application = 'miniPic'
             LEFT JOIN menu AS m ON im.category = m.id
             WHERE im.unvisible = 0
               AND it.is_active = 1
             ORDER BY im.id DESC
             LIMIT {$limit}"
        );
        $sql->execute();
        $items = [];
        foreach ($sql as $row) {
            $price = (float)$row[2];
            if ($price < 0.01) {
                // No price on the item itself: use the lowest positive price of its variants
                foreach ($this->getItemVariants_CC((int)$row[0]) as $variant) {
                    if ($variant['price'] > 0 && ($price < 0.01 || $variant['price'] < $price)) {
                        $price = $variant['price'];
                    }
                }
            }
            $items[] = [
                'id'            => $row[0],
                'name'          => $row[1],
                'price'         => $price,
                'brand'         => $row[3],
                'url'           => $row[4],
                'pic'           => $row[5],
                'ready'         => (int)$row[6],
                'category_name' => (string)($row[7] ?? ''),
                'preorder_date' => self::activePreorderDate_CC($row[8] ?? null),
            ];
        }
        return $items;
    }

    /**
     * Get bestseller items for the homepage.
     * Refactored version of getBestsellersItem() with clean return array and 6 items.
     */
    public function getBestsellersItem_CC(int $limit = 6): array
    {
        $limit       = (int)$limit;
        $lang        = defined('SITE_LANG') ? SITE_LANG : 'en';
        $menuSlugCol = self::langCols_CC()['slug'];
        $sql = $this->db_obj->prepare(
            "SELECT im.id,
                    it.name,
                    it.price,
                    b.name AS brand_name,
                    it.url,
                    f.file_name,
                    im.ready,
                    m.{$menuSlugCol} AS category_name,
                    im.preorder_date
             FROM items_main AS im
             INNER JOIN item_translations AS it
                 ON it.item_id = im.id AND it.lang = '{$lang}'
             INNER JOIN brands AS b ON im.brand = b.id
             INNER JOIN files AS f
                 ON im.id = f.id_items AND f.application = 'miniPic'
             LEFT JOIN menu AS m ON im.category = m.id
             WHERE it.bestsellers = 1
               AND im.unvisible = 0
               AND it.is_active = 1
             ORDER BY im.id DESC
             LIMIT {$limit}"
        );
        $sql->execute();
        $items = [];
        foreach ($sql as $row) {
            $items[] = [
                'id'            => $row[0],
                'name'          => $row[1],
                'price'         => (float)$row[2],
                'brand'         => $row[3],
                'url'           => $row[4],
                'pic'           => $row[5],
                'ready'         => (int)$row[6],
                'category_name' => (string)($row[7] ?? ''),
                'preorder_date' => self::activePreorderDate_CC($row[8] ?? null),
            ];
        }
        return $items;
    }

    /**
     * Get paginated visible items for a given category ID with their miniPic.
     * Returns array of item arrays with keys: id, name, price, brand, url, pic, ready, category_name.
     */
    public function getItemsByCategoryId_CC(int $categoryId, int $limit = 24, int $offset = 0): array
    {
        $lang        = defined('SITE_LANG') ? SITE_LANG : 'en';
        $menuSlugCol = self::langCols_CC()['slug'];
        $sql = $this->db_obj->prepare(
            "SELECT im.id,
                    it.name,
                    it.price,
                    b.name AS brand_name,
                    it.url,
                    f.file_name,
                    im.ready,
                    m.{$menuSlugCol} AS category_name,
                    im.preorder_date
             FROM items_main AS im
             INNER JOIN item_translations AS it
                 ON it.item_id = im.id AND it.lang = '{$lang}'
             INNER JOIN brands AS b ON im.brand = b.id
             INNER JOIN files AS f
                 ON im.id = f.id_items AND f.application = 'miniPic'
             LEFT JOIN menu AS m ON im.category = m.id
             WHERE im.category = ?
               AND im.unvisible = 0
               AND it.is_active = 1
             ORDER BY im.id DESC
             LIMIT ? OFFSET ?"
        );
        $sql->bindValue(1, $categoryId, PDO::PARAM_INT);
        $sql->bindValue(2, $limit, PDO::PARAM_INT);
        $sql->bindValue(3, $offset, PDO::PARAM_INT);
        $sql->execute();
        $items = [];
        foreach ($sql as $row) {
            $items[] = [
                'id'            => $row[0],
                'name'          => $row[1],
                'price'         => (float)$row[2],
                'brand'         => $row[3],
                'url'           => $row[4],
                'pic'           => $row[5],
                'ready'         => (int)$row[6],
                'category_name' => (string)($row[7] ?? ''),
                'preorder_date' => self::activePreorderDate_CC($row[8] ?? null),
            ];
        }
        return $items;
    }

    /**
     * Count all visible items for a given category ID.
     */
    public function countItemsByCategoryId_CC(int $categoryId): int
    {
        $lang = defined('SITE_LANG') ? SITE_LANG : 'en';
        $sql  = $this->db_obj->prepare(
            "SELECT COUNT(*)
             FROM items_main AS im
             INNER JOIN item_translations AS it
                 ON it.item_id = im.id AND it.lang = '{$lang}'
             INNER JOIN files AS f
                 ON im.id = f.id_items AND f.application = 'miniPic'
             WHERE im.category = ?
               AND im.unvisible = 0
               AND it.is_active = 1"
        );
        $sql->bindValue(1, $categoryId, PDO::PARAM_INT);
        $sql->execute();
        return (int)$sql->fetchColumn();
    }

    /**
     * Load a category by its stable database ID.
     * Returns ['id', 'name', 'slug', 'inherit'] for the active SITE_LANG, or null if not found.
     * Preferred over getCategoryBySlug_CC() when the ID is known (language-independent).
     */
    public function getCategoryById_CC(int $id): ?array
    {
        $cols    = self::langCols_CC();
        $nameCol = $cols['name'];
        $slugCol = $cols['slug'];
        $sql = $this->db_obj->prepare(
            "SELECT id, {$nameCol} AS name, {$slugCol} AS slug, inherit
             FROM menu
             WHERE id = ?
             LIMIT 1"
        );
        $sql->bindValue(1, $id, PDO::PARAM_INT);
        $sql->execute();
        $row = $sql->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Find a category by URL slug using the language-aware slug column.
     * Returns ['id', 'name', 'slug', 'inherit'] or null if not found.
     * 'name' is the display name, 'slug' is the URL slug (both for the active SITE_LANG).
     */
    public function getCategoryBySlug_CC(string $slug): ?array
    {
        $cols    = self::langCols_CC();
        $nameCol = $cols['name'];
        $slugCol = $cols['slug'];
        $sql = $this->db_obj->prepare(
            "SELECT id, {$nameCol} AS name, {$slugCol} AS slug, inherit
             FROM menu
             WHERE {$slugCol} = ?
               AND inherit = 0
             LIMIT 1"
        );
        $sql->bindValue(1, $slug, PDO::PARAM_STR);
        $sql->execute();
        $row = $sql->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Load all active filter groups for a category with their active filter values.
     * Used to build the mega-menu / offcanvas navigation for a category.
     * Groups and values are both ordered by sort_order ASC.
     *
     * Returns array of groups, each with a nested 'values' key:
     * [['id', 'name', 'slug', 'code', 'sort_order', 'values' => [...]], ...]
     */
    public function getFilterMenuData_CC(int $categoryId): array
    {
        $cols    = self::langCols_CC();
        $nameCol = $cols['name'];
        $slugCol = $cols['slug'];

        $grpSql = $this->db_obj->prepare(
            "SELECT id, {$nameCol} AS name, {$slugCol} AS slug, code, sort_order
             FROM filter_groups
             WHERE category_id = ? AND is_active = 1
             ORDER BY sort_order ASC"
        );
        $grpSql->bindValue(1, $categoryId, PDO::PARAM_INT);
        $grpSql->execute();
        $groups = $grpSql->fetchAll(PDO::FETCH_ASSOC);

        $valSql = $this->db_obj->prepare(
            "SELECT id, {$nameCol} AS name, {$slugCol} AS slug, code, sort_order
             FROM filter_values
             WHERE group_id = ? AND is_active = 1
             ORDER BY sort_order ASC"
        );

        foreach ($groups as &$group) {
            $valSql->bindValue(1, (int)$group['id'], PDO::PARAM_INT);
            $valSql->execute();
            $group['values'] = $valSql->fetchAll(PDO::FETCH_ASSOC);
        }
        unset($group);

        return $groups;
    }

    /**
     * Return all visible knife brands from the knife_menu_brand helper table,
     * joined with the brands table, ordered by sort_order then name.
     * Used to render the Brands group in the Knives mega-menu.
     *
     * @return array  Each row: ['id', 'name', 'slug']
     */
    public function getKnifeMenuBrands_CC(): array
    {
        $sql = $this->db_obj->prepare(
            "SELECT b.id, b.name, b.slug
             FROM knife_menu_brand kmb
             JOIN brands b ON b.id = kmb.brands_id
             WHERE kmb.is_visible = 1
             ORDER BY kmb.sort_order ASC, b.name ASC"
        );
        $sql->execute();
        return $sql->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Find a static CMS page by URL slug (sitecontent.url field).
     * Returns the full row as associative array or null if not found.
     */
    public function getPageBySlug_CC(string $slug): ?array
    {
        $sql = $this->db_obj->prepare(
            "SELECT *
             FROM sitecontent
             WHERE url = ?
             LIMIT 1"
        );
        $sql->bindValue(1, $slug, PDO::PARAM_STR);
        $sql->execute();
        $row = $sql->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Find a CMS page in the `object` table by URL slug and active language.
     * Respects SITE_LANG constant and filters out soft-deleted rows (del='0').
     * Returns the row as associative array or null if not found.
     */
    public function getObjectPageBySlug_CC(string $slug): ?array
    {
        $sql = $this->db_obj->prepare(
            "SELECT id, title, url, description, text, language
             FROM object
             WHERE url      = ?
               AND language = ?
               AND del      = '0'
             LIMIT 1"
        );
        $sql->bindValue(1, $slug,     PDO::PARAM_STR);
        $sql->bindValue(2, SITE_LANG, PDO::PARAM_STR);
        $sql->execute();
        $row = $sql->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Fetch all active stories (object.type=2) for the active language, ordered by position.
     * Returns array of rows with: id, position, date, title, url, author, description, text, plain_text.
     */
    public function getAllObjectStories_CC(): array
    {
        $sql = $this->db_obj->prepare(
            "SELECT id, position, date, title, url, author, description, text, plain_text
             FROM object
             WHERE type     = 2
               AND language = ?
               AND del      = '0'
             ORDER BY date DESC"
        );
        $sql->bindValue(1, SITE_LANG, PDO::PARAM_STR);
        $sql->execute();
        return $sql->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Find a single story (object.type=2) by URL slug for the active language.
     * Returns the row as associative array or null if not found.
     */
    public function getObjectStoryBySlug_CC(string $slug): ?array
    {
        $sql = $this->db_obj->prepare(
            "SELECT id, position, date, title, url, author, description, text, plain_text
             FROM object
             WHERE url      = ?
               AND type     = 2
               AND language = ?
               AND del      = '0'
             LIMIT 1"
        );
        $sql->bindValue(1, $slug,     PDO::PARAM_STR);
        $sql->bindValue(2, SITE_LANG, PDO::PARAM_STR);
        $sql->execute();
        $row = $sql->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Find a story / article by URL slug (story.url field).
     * Returns the full row as associative array or null if not found.
     */
    public function getStoryBySlug_CC(string $slug): ?array
    {
        $sql = $this->db_obj->prepare(
            "SELECT *
             FROM story
             WHERE url = ?
             LIMIT 1"
        );
        $sql->bindValue(1, $slug, PDO::PARAM_STR);
        $sql->execute();
        $row = $sql->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    // ── Filter system methods ─────────────────────────────────────────────────

    /**
     * Find a brand by its URL slug.
     * Returns ['id', 'name', 'slug', 'logo_name'] or null.
     */
    public function getBrandBySlug_CC(string $slug): ?array
    {
        $sql = $this->db_obj->prepare(
            "SELECT id, name, slug, logo_name
             FROM brands
             WHERE slug = ?
             LIMIT 1"
        );
        $sql->bindValue(1, $slug, PDO::PARAM_STR);
        $sql->execute();
        $row = $sql->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * URL slug of a brand by its id (for /brand/<slug> links); null when the brand does not exist.
     */
    public function getBrandSlugById_CC(int $brandId): ?string
    {
        $sql = $this->db_obj->prepare('SELECT slug FROM brands WHERE id = ? LIMIT 1');
        $sql->bindValue(1, $brandId, PDO::PARAM_INT);
        $sql->execute();
        $slug = $sql->fetchColumn();
        return ($slug !== false && $slug !== '') ? (string)$slug : null;
    }

    /**
     * Find an active filter group for a given category by its language-aware slug.
     * Returns ['id', 'name', 'slug', 'code', 'sort_order'] or null.
     * 'code' is the stable internal key independent of language and URL.
     */
    public function getFilterGroupBySlug_CC(int $categoryId, string $slug): ?array
    {
        $cols    = self::langCols_CC();
        $nameCol = $cols['name'];
        $slugCol = $cols['slug'];
        $sql = $this->db_obj->prepare(
            "SELECT id, {$nameCol} AS name, {$slugCol} AS slug, code, sort_order
             FROM filter_groups
             WHERE category_id = ? AND {$slugCol} = ? AND is_active = 1
             LIMIT 1"
        );
        $sql->bindValue(1, $categoryId, PDO::PARAM_INT);
        $sql->bindValue(2, $slug, PDO::PARAM_STR);
        $sql->execute();
        $row = $sql->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Find an active filter value within a group by its language-aware slug.
     * Returns ['id', 'name', 'slug', 'code', 'sort_order'] or null.
     * 'code' is the stable internal key independent of language and URL.
     */
    public function getFilterValueBySlug_CC(int $groupId, string $slug): ?array
    {
        $cols    = self::langCols_CC();
        $nameCol = $cols['name'];
        $slugCol = $cols['slug'];
        $sql = $this->db_obj->prepare(
            "SELECT id, {$nameCol} AS name, {$slugCol} AS slug, code, sort_order
             FROM filter_values
             WHERE group_id = ? AND {$slugCol} = ? AND is_active = 1
             LIMIT 1"
        );
        $sql->bindValue(1, $groupId, PDO::PARAM_INT);
        $sql->bindValue(2, $slug, PDO::PARAM_STR);
        $sql->execute();
        $row = $sql->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Paginated items filtered by a filter_value via item_filter_map.
     */
    public function getItemsByFilterValue_CC(
        int $categoryId,
        int $filterValueId,
        int $limit,
        int $offset
    ): array {
        $lang        = defined('SITE_LANG') ? SITE_LANG : 'en';
        $menuSlugCol = self::langCols_CC()['slug'];
        $sql = $this->db_obj->prepare(
            "SELECT im.id,
                    it.name,
                    it.price,
                    b.name AS brand_name,
                    it.url,
                    f.file_name,
                    im.ready,
                    m.{$menuSlugCol} AS category_name,
                    im.preorder_date
             FROM items_main AS im
             INNER JOIN item_translations AS it
                 ON it.item_id = im.id AND it.lang = '{$lang}'
             INNER JOIN item_filter_map
                 ON im.id = item_filter_map.item_id
             INNER JOIN brands AS b ON im.brand = b.id
             INNER JOIN files AS f
                 ON im.id = f.id_items AND f.application = 'miniPic'
             LEFT JOIN menu AS m ON im.category = m.id
             WHERE im.category = ?
               AND item_filter_map.filter_value_id = ?
               AND im.unvisible = 0
               AND it.is_active = 1
             ORDER BY im.id DESC
             LIMIT ? OFFSET ?"
        );
        $sql->bindValue(1, $categoryId, PDO::PARAM_INT);
        $sql->bindValue(2, $filterValueId, PDO::PARAM_INT);
        $sql->bindValue(3, $limit, PDO::PARAM_INT);
        $sql->bindValue(4, $offset, PDO::PARAM_INT);
        $sql->execute();
        $items = [];
        foreach ($sql as $row) {
            $items[] = [
                'id'            => $row[0],
                'name'          => $row[1],
                'price'         => (float)$row[2],
                'brand'         => $row[3],
                'url'           => $row[4],
                'pic'           => $row[5],
                'ready'         => (int)$row[6],
                'category_name' => (string)($row[7] ?? ''),
                'preorder_date' => self::activePreorderDate_CC($row[8] ?? null),
            ];
        }
        return $items;
    }

    /**
     * Count items filtered by a filter_value via item_filter_map.
     */
    public function countItemsByFilterValue_CC(int $categoryId, int $filterValueId): int
    {
        $lang = defined('SITE_LANG') ? SITE_LANG : 'en';
        $sql  = $this->db_obj->prepare(
            "SELECT COUNT(*)
             FROM items_main AS im
             INNER JOIN item_translations AS it
                 ON it.item_id = im.id AND it.lang = '{$lang}'
             INNER JOIN item_filter_map
                 ON im.id = item_filter_map.item_id
             INNER JOIN files AS f
                 ON im.id = f.id_items AND f.application = 'miniPic'
             WHERE im.category = ?
               AND item_filter_map.filter_value_id = ?
               AND im.unvisible = 0
               AND it.is_active = 1"
        );
        $sql->bindValue(1, $categoryId, PDO::PARAM_INT);
        $sql->bindValue(2, $filterValueId, PDO::PARAM_INT);
        $sql->execute();
        return (int)$sql->fetchColumn();
    }

    /**
     * Count the items of a category that are in a filter group (item_filter_map.filter_group_id), whatever the
     * value. Used for groups without values (stored with filter_value_id = 0).
     */
    public function countItemsByFilterGroup_CC(int $categoryId, int $filterGroupId): int
    {
        $lang = defined('SITE_LANG') ? SITE_LANG : 'en';
        $sql  = $this->db_obj->prepare(
            "SELECT COUNT(*)
             FROM items_main AS im
             INNER JOIN item_translations AS it
                 ON it.item_id = im.id AND it.lang = '{$lang}'
             INNER JOIN files AS f
                 ON im.id = f.id_items AND f.application = 'miniPic'
             WHERE im.category = ?
               AND im.id IN (SELECT item_id FROM item_filter_map WHERE filter_group_id = ?)
               AND im.unvisible = 0
               AND it.is_active = 1"
        );
        $sql->bindValue(1, $categoryId, PDO::PARAM_INT);
        $sql->bindValue(2, $filterGroupId, PDO::PARAM_INT);
        $sql->execute();
        return (int)$sql->fetchColumn();
    }

    /**
     * Paginated items of a category that are in a filter group (see countItemsByFilterGroup_CC).
     * Same row shape as getItemsByFilterValue_CC.
     */
    public function getItemsByFilterGroup_CC(
        int $categoryId,
        int $filterGroupId,
        int $limit,
        int $offset
    ): array {
        $lang        = defined('SITE_LANG') ? SITE_LANG : 'en';
        $menuSlugCol = self::langCols_CC()['slug'];
        $sql = $this->db_obj->prepare(
            "SELECT im.id,
                    it.name,
                    it.price,
                    b.name AS brand_name,
                    it.url,
                    f.file_name,
                    im.ready,
                    m.{$menuSlugCol} AS category_name,
                    im.preorder_date
             FROM items_main AS im
             INNER JOIN item_translations AS it
                 ON it.item_id = im.id AND it.lang = '{$lang}'
             INNER JOIN brands AS b ON im.brand = b.id
             INNER JOIN files AS f
                 ON im.id = f.id_items AND f.application = 'miniPic'
             LEFT JOIN menu AS m ON im.category = m.id
             WHERE im.category = ?
               AND im.id IN (SELECT item_id FROM item_filter_map WHERE filter_group_id = ?)
               AND im.unvisible = 0
               AND it.is_active = 1
             ORDER BY im.id DESC
             LIMIT ? OFFSET ?"
        );
        $sql->bindValue(1, $categoryId, PDO::PARAM_INT);
        $sql->bindValue(2, $filterGroupId, PDO::PARAM_INT);
        $sql->bindValue(3, $limit, PDO::PARAM_INT);
        $sql->bindValue(4, $offset, PDO::PARAM_INT);
        $sql->execute();
        $items = [];
        foreach ($sql as $row) {
            $items[] = [
                'id'            => $row[0],
                'name'          => $row[1],
                'price'         => (float)$row[2],
                'brand'         => $row[3],
                'url'           => $row[4],
                'pic'           => $row[5],
                'ready'         => (int)$row[6],
                'category_name' => (string)($row[7] ?? ''),
                'preorder_date' => self::activePreorderDate_CC($row[8] ?? null),
            ];
        }
        return $items;
    }

    /**
     * Paginated items filtered by brand within a category.
     */
    public function getItemsByBrandInCategory_CC(
        int $categoryId,
        int $brandId,
        int $limit,
        int $offset
    ): array {
        $lang        = defined('SITE_LANG') ? SITE_LANG : 'en';
        $menuSlugCol = self::langCols_CC()['slug'];
        $sql = $this->db_obj->prepare(
            "SELECT im.id,
                    it.name,
                    it.price,
                    b.name AS brand_name,
                    it.url,
                    f.file_name,
                    im.ready,
                    m.{$menuSlugCol} AS category_name,
                    im.preorder_date
             FROM items_main AS im
             INNER JOIN item_translations AS it
                 ON it.item_id = im.id AND it.lang = '{$lang}'
             INNER JOIN brands AS b ON im.brand = b.id
             INNER JOIN files AS f
                 ON im.id = f.id_items AND f.application = 'miniPic'
             LEFT JOIN menu AS m ON im.category = m.id
             WHERE im.category = ?
               AND im.brand = ?
               AND im.unvisible = 0
               AND it.is_active = 1
             ORDER BY im.id DESC
             LIMIT ? OFFSET ?"
        );
        $sql->bindValue(1, $categoryId, PDO::PARAM_INT);
        $sql->bindValue(2, $brandId, PDO::PARAM_INT);
        $sql->bindValue(3, $limit, PDO::PARAM_INT);
        $sql->bindValue(4, $offset, PDO::PARAM_INT);
        $sql->execute();
        $items = [];
        foreach ($sql as $row) {
            $items[] = [
                'id'            => $row[0],
                'name'          => $row[1],
                'price'         => (float)$row[2],
                'brand'         => $row[3],
                'url'           => $row[4],
                'pic'           => $row[5],
                'ready'         => (int)$row[6],
                'category_name' => (string)($row[7] ?? ''),
                'preorder_date' => self::activePreorderDate_CC($row[8] ?? null),
            ];
        }
        return $items;
    }

    /**
     * Count items filtered by brand within a category.
     */
    public function countItemsByBrandInCategory_CC(int $categoryId, int $brandId): int
    {
        $lang = defined('SITE_LANG') ? SITE_LANG : 'en';
        $sql  = $this->db_obj->prepare(
            "SELECT COUNT(*)
             FROM items_main AS im
             INNER JOIN item_translations AS it
                 ON it.item_id = im.id AND it.lang = '{$lang}'
             INNER JOIN files AS f
                 ON im.id = f.id_items AND f.application = 'miniPic'
             WHERE im.category = ?
               AND im.brand = ?
               AND im.unvisible = 0
               AND it.is_active = 1"
        );
        $sql->bindValue(1, $categoryId, PDO::PARAM_INT);
        $sql->bindValue(2, $brandId, PDO::PARAM_INT);
        $sql->execute();
        return (int)$sql->fetchColumn();
    }

    /**
     * Paginated items of one brand across ALL categories (page /brand/<slug>).
     * Same row shape as getItemsByBrandInCategory_CC().
     */
    public function getItemsByBrand_CC(int $brandId, int $limit, int $offset): array
    {
        $lang        = defined('SITE_LANG') ? SITE_LANG : 'en';
        $menuSlugCol = self::langCols_CC()['slug'];
        $sql = $this->db_obj->prepare(
            "SELECT im.id,
                    it.name,
                    it.price,
                    b.name AS brand_name,
                    it.url,
                    f.file_name,
                    im.ready,
                    m.{$menuSlugCol} AS category_name,
                    im.preorder_date
             FROM items_main AS im
             INNER JOIN item_translations AS it
                 ON it.item_id = im.id AND it.lang = '{$lang}'
             INNER JOIN brands AS b ON im.brand = b.id
             INNER JOIN files AS f
                 ON im.id = f.id_items AND f.application = 'miniPic'
             INNER JOIN menu AS m ON im.category = m.id
             WHERE im.brand = ?
               AND im.unvisible = 0
               AND it.is_active = 1
             ORDER BY im.id DESC
             LIMIT ? OFFSET ?"
        );
        $sql->bindValue(1, $brandId, PDO::PARAM_INT);
        $sql->bindValue(2, $limit, PDO::PARAM_INT);
        $sql->bindValue(3, $offset, PDO::PARAM_INT);
        $sql->execute();
        $items = [];
        foreach ($sql as $row) {
            $items[] = [
                'id'            => $row[0],
                'name'          => $row[1],
                'price'         => (float)$row[2],
                'brand'         => $row[3],
                'url'           => $row[4],
                'pic'           => $row[5],
                'ready'         => (int)$row[6],
                'category_name' => (string)($row[7] ?? ''),
                'preorder_date' => self::activePreorderDate_CC($row[8] ?? null),
            ];
        }
        return $items;
    }

    /**
     * Count the items of one brand across all categories (same conditions as getItemsByBrand_CC()).
     */
    public function countItemsByBrand_CC(int $brandId): int
    {
        $lang = defined('SITE_LANG') ? SITE_LANG : 'en';
        $sql  = $this->db_obj->prepare(
            "SELECT COUNT(*)
             FROM items_main AS im
             INNER JOIN item_translations AS it
                 ON it.item_id = im.id AND it.lang = '{$lang}'
             INNER JOIN files AS f
                 ON im.id = f.id_items AND f.application = 'miniPic'
             INNER JOIN menu AS m ON im.category = m.id
             WHERE im.brand = ?
               AND im.unvisible = 0
               AND it.is_active = 1"
        );
        $sql->bindValue(1, $brandId, PDO::PARAM_INT);
        $sql->execute();
        return (int)$sql->fetchColumn();
    }

    /**
     * Paginated items for shop filters: best-sellers, featured, new-arrivals.
     * $shopSlug must be a validated value from filter_values.slug.
     */
    public function getItemsByShopFilter_CC(
        int $categoryId,
        string $shopSlug,
        int $limit,
        int $offset
    ): array {
        // Promotion and Second hand are reserved for the future — return nothing.
        if ($shopSlug === 'promotion' || $shopSlug === 'second-hand') {
            return [];
        }

        $lang        = defined('SITE_LANG') ? SITE_LANG : 'en';
        $menuSlugCol = self::langCols_CC()['slug'];
        // New Arrivals: last 72 added items (highest id) in the category, paginated.
        if ($shopSlug === 'new-arrivals' || $shopSlug === 'novi-artikuli') {
            $sql = $this->db_obj->prepare(
                "SELECT na.id,
                        na.name,
                        na.price,
                        b.name AS brand_name,
                        na.url,
                        f.file_name,
                        na.ready,
                        m.{$menuSlugCol} AS category_name,
                        na.preorder_date
                 FROM (
                     SELECT im2.id, it2.name, it2.price, it2.url, im2.ready, im2.preorder_date, im2.brand, im2.category
                     FROM items_main AS im2
                     INNER JOIN item_translations AS it2
                         ON it2.item_id = im2.id AND it2.lang = '{$lang}'
                     WHERE im2.category = ? AND im2.unvisible = 0 AND it2.is_active = 1
                     ORDER BY im2.id DESC
                     LIMIT 72
                 ) AS na
                 INNER JOIN brands AS b ON na.brand = b.id
                 INNER JOIN files AS f  ON na.id = f.id_items AND f.application = 'miniPic'
                 LEFT JOIN menu AS m    ON na.category = m.id
                 ORDER BY na.id DESC
                 LIMIT ? OFFSET ?"
            );
            $sql->bindValue(1, $categoryId, PDO::PARAM_INT);
            $sql->bindValue(2, $limit,      PDO::PARAM_INT);
            $sql->bindValue(3, $offset,     PDO::PARAM_INT);
            $sql->execute();
            $items = [];
            foreach ($sql as $row) {
                $items[] = [
                    'id'            => $row[0],
                    'name'          => $row[1],
                    'price'         => (float)$row[2],
                    'brand'         => $row[3],
                    'url'           => $row[4],
                    'pic'           => $row[5],
                    'ready'         => (int)$row[6],
                    'category_name' => (string)($row[7] ?? ''),
                    'preorder_date' => self::activePreorderDate_CC($row[8] ?? null),
                ];
            }
            return $items;
        }

        // Best Sellers and Featured Products.
        $extraWhere = match ($shopSlug) {
            'best-sellers' => "AND it.bestsellers = 1",
            'featured'     => "AND it.recommended = 1",
            'nai-prodavani' => "AND it.bestsellers = 1",
            'preporychani'     => "AND it.recommended = 1",
            default        => "AND 1=0",
        };
        $sql = $this->db_obj->prepare(
            "SELECT im.id,
                    it.name,
                    it.price,
                    b.name AS brand_name,
                    it.url,
                    f.file_name,
                    im.ready,
                    m.{$menuSlugCol} AS category_name,
                    im.preorder_date
             FROM items_main AS im
             INNER JOIN item_translations AS it
                 ON it.item_id = im.id AND it.lang = '{$lang}'
             INNER JOIN brands AS b ON im.brand = b.id
             INNER JOIN files AS f
                 ON im.id = f.id_items AND f.application = 'miniPic'
             LEFT JOIN menu AS m ON im.category = m.id
             WHERE im.category = ?
               AND im.unvisible = 0
               AND it.is_active = 1
               {$extraWhere}
             ORDER BY im.id DESC
             LIMIT ? OFFSET ?"
        );
        $sql->bindValue(1, $categoryId, PDO::PARAM_INT);
        $sql->bindValue(2, $limit,      PDO::PARAM_INT);
        $sql->bindValue(3, $offset,     PDO::PARAM_INT);
        $sql->execute();
        $items = [];
        foreach ($sql as $row) {
            $items[] = [
                'id'            => $row[0],
                'name'          => $row[1],
                'price'         => (float)$row[2],
                'brand'         => $row[3],
                'url'           => $row[4],
                'pic'           => $row[5],
                'ready'         => (int)$row[6],
                'category_name' => (string)($row[7] ?? ''),
                'preorder_date' => self::activePreorderDate_CC($row[8] ?? null),
            ];
        }
        return $items;
    }

    /**
     * Count items for shop filters.
     */
    public function countItemsByShopFilter_CC(int $categoryId, string $shopSlug): int
    {
        // Promotion and Second hand are reserved for the future.
        if ($shopSlug === 'promotion' || $shopSlug === 'second-hand') {
            return 0;
        }

        $lang = defined('SITE_LANG') ? SITE_LANG : 'en';

        // New Arrivals: count is capped at 72 (only the last 72 added items are shown).
        if ($shopSlug === 'new-arrivals' || $shopSlug === 'novi-artikuli') {
            $sql = $this->db_obj->prepare(
                "SELECT COUNT(*) FROM (
                     SELECT im.id FROM items_main AS im
                     INNER JOIN item_translations AS it
                         ON it.item_id = im.id AND it.lang = '{$lang}'
                     INNER JOIN files AS f
                         ON im.id = f.id_items AND f.application = 'miniPic'
                     WHERE im.category = ?
                       AND im.unvisible = 0
                       AND it.is_active = 1
                     ORDER BY im.id DESC
                     LIMIT 72
                 ) AS na"
            );
            $sql->bindValue(1, $categoryId, PDO::PARAM_INT);
            $sql->execute();
            return (int)$sql->fetchColumn();
        }

        $extraWhere = match ($shopSlug) {
            'best-sellers' => "AND it.bestsellers = 1",
            'featured'     => "AND it.recommended = 1",
            'nai-prodavani' => "AND it.bestsellers = 1",
            'preporychani'     => "AND it.recommended = 1",
            default        => "AND 1=0",
        };
        $sql = $this->db_obj->prepare(
            "SELECT COUNT(*)
             FROM items_main AS im
             INNER JOIN item_translations AS it
                 ON it.item_id = im.id AND it.lang = '{$lang}'
             INNER JOIN files AS f
                 ON im.id = f.id_items AND f.application = 'miniPic'
             WHERE im.category = ?
               AND im.unvisible = 0
               AND it.is_active = 1
               {$extraWhere}"
        );
        $sql->bindValue(1, $categoryId, PDO::PARAM_INT);
        $sql->execute();
        return (int)$sql->fetchColumn();
    }

    /**
     * Paginated items filtered by price range.
     * $priceMax = null means no upper bound (>= $priceMin).
     * Price range pages order by price ASC so the user sees cheapest first.
     */
    public function getItemsByPriceRange_CC(
        int $categoryId,
        float $priceMin,
        ?float $priceMax,
        int $limit,
        int $offset
    ): array {
        $lang        = defined('SITE_LANG') ? SITE_LANG : 'en';
        $menuSlugCol = self::langCols_CC()['slug'];
        if ($priceMax !== null) {
            $priceWhere = "AND it.price BETWEEN ? AND ?";
        } else {
            $priceWhere = "AND it.price >= ?";
        }
        $sql = $this->db_obj->prepare(
            "SELECT im.id,
                    it.name,
                    it.price,
                    b.name AS brand_name,
                    it.url,
                    f.file_name,
                    im.ready,
                    m.{$menuSlugCol} AS category_name,
                    im.preorder_date
             FROM items_main AS im
             INNER JOIN item_translations AS it
                 ON it.item_id = im.id AND it.lang = '{$lang}'
             INNER JOIN brands AS b ON im.brand = b.id
             INNER JOIN files AS f
                 ON im.id = f.id_items AND f.application = 'miniPic'
             LEFT JOIN menu AS m ON im.category = m.id
             WHERE im.category = ?
               AND im.unvisible = 0
               AND it.is_active = 1
               AND it.price > 0
               {$priceWhere}
             ORDER BY it.price ASC, im.id DESC
             LIMIT ? OFFSET ?"
        );
        $paramIndex = 1;
        $sql->bindValue($paramIndex++, $categoryId, PDO::PARAM_INT);
        $sql->bindValue($paramIndex++, $priceMin, PDO::PARAM_STR);
        if ($priceMax !== null) {
            $sql->bindValue($paramIndex++, $priceMax, PDO::PARAM_STR);
        }
        $sql->bindValue($paramIndex++, $limit, PDO::PARAM_INT);
        $sql->bindValue($paramIndex, $offset, PDO::PARAM_INT);
        $sql->execute();
        $items = [];
        foreach ($sql as $row) {
            $items[] = [
                'id'            => $row[0],
                'name'          => $row[1],
                'price'         => (float)$row[2],
                'brand'         => $row[3],
                'url'           => $row[4],
                'pic'           => $row[5],
                'ready'         => (int)$row[6],
                'category_name' => (string)($row[7] ?? ''),
                'preorder_date' => self::activePreorderDate_CC($row[8] ?? null),
            ];
        }
        return $items;
    }

    /**
     * Count items filtered by price range.
     */
    public function countItemsByPriceRange_CC(
        int $categoryId,
        float $priceMin,
        ?float $priceMax
    ): int {
        $lang = defined('SITE_LANG') ? SITE_LANG : 'en';
        if ($priceMax !== null) {
            $priceWhere = "AND it.price BETWEEN ? AND ?";
        } else {
            $priceWhere = "AND it.price >= ?";
        }
        $sql = $this->db_obj->prepare(
            "SELECT COUNT(*)
             FROM items_main AS im
             INNER JOIN item_translations AS it
                 ON it.item_id = im.id AND it.lang = '{$lang}'
             INNER JOIN files AS f
                 ON im.id = f.id_items AND f.application = 'miniPic'
             WHERE im.category = ?
               AND im.unvisible = 0
               AND it.is_active = 1
               AND it.price > 0
               {$priceWhere}"
        );
        $sql->bindValue(1, $categoryId, PDO::PARAM_INT);
        $sql->bindValue(2, $priceMin, PDO::PARAM_STR);
        if ($priceMax !== null) {
            $sql->bindValue(3, $priceMax, PDO::PARAM_STR);
        }
        $sql->execute();
        return (int)$sql->fetchColumn();
    }


    /**
     * Find an active filter group for a category by its stable internal code.
     * Use when you know the code (e.g. 'steel', 'type') but not the slug.
     * Returns ['id', 'name', 'slug', 'code'] for the active SITE_LANG, or null.
     */
    public function getFilterGroupByCode_CC(int $catId, string $code): ?array
    {
        $cols    = self::langCols_CC();
        $nameCol = $cols['name'];
        $slugCol = $cols['slug'];
        $sql = $this->db_obj->prepare(
            "SELECT id, {$nameCol} AS name, {$slugCol} AS slug, code
             FROM filter_groups
             WHERE category_id = ?
               AND code = ?
               AND is_active = 1
             LIMIT 1"
        );
        $sql->bindValue(1, $catId, PDO::PARAM_INT);
        $sql->bindValue(2, $code, PDO::PARAM_STR);
        $sql->execute();
        $row = $sql->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Get all active filter values for a filter group ordered by sort_order.
     * Returns [['id', 'name', 'slug'], ...]
     */
    public function getFilterValuesByGroupId_CC(int $groupId): array
    {
        $cols    = self::langCols_CC();
        $nameCol = $cols['name'];
        $slugCol = $cols['slug'];
        $sql = $this->db_obj->prepare(
            "SELECT id, {$nameCol} AS name, {$slugCol} AS slug
             FROM filter_values
             WHERE group_id = ?
               AND is_active = 1
             ORDER BY sort_order ASC, {$nameCol} ASC"
        );
        $sql->bindValue(1, $groupId, PDO::PARAM_INT);
        $sql->execute();
        return $sql->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Search filter_values in a group by name (en/bg) or code using LIKE.
     * Used by the WMS knife autocomplete endpoint.
     * Returns [['id', 'name', 'code'], ...]
     */
    public function searchFilterValues_CC(int $groupId, string $term): array
    {
        $like = '%' . $term . '%';
        $stmt = $this->db_obj->prepare(
            'SELECT id, name_en AS name, code
             FROM filter_values
             WHERE group_id = ? AND is_active = 1
               AND (name_en LIKE ? OR name_bg LIKE ? OR code LIKE ?)
             ORDER BY name_en
             LIMIT 25'
        );
        $stmt->execute([$groupId, $like, $like, $like]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Add a new filter_value to a group, or return the existing one if the
     * generated code is already taken.
     * Returns ['id' => int, 'name' => string, 'created' => bool].
     */
    public function addOrGetFilterValue_CC(int $groupId, string $name): array
    {
        $code = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '_', $name), '_'));
        $slug = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $name), '-'));

        $stmtChk = $this->db_obj->prepare(
            'SELECT id, name_en FROM filter_values WHERE group_id = ? AND code = ? LIMIT 1'
        );
        $stmtChk->execute([$groupId, $code]);
        $existing = $stmtChk->fetch(PDO::FETCH_ASSOC);

        if ($existing) {
            return [
                'id'      => (int)$existing['id'],
                'name'    => $existing['name_en'],
                'created' => false,
            ];
        }

        $this->db_obj->prepare(
            'INSERT INTO filter_values
                 (group_id, code, name_bg, slug_bg, name_en, slug_en, sort_order, is_active)
             VALUES (?, ?, ?, ?, ?, ?, 0, 1)'
        )->execute([$groupId, $code, $name, $slug, $name, $slug]);

        return [
            'id'      => (int)$this->db_obj->lastInsertId(),
            'name'    => $name,
            'created' => true,
        ];
    }

    /**
     * Set or clear a brand's visibility in knife_menu_brand.
     * Inserts a new row (with sort_order = max+10) when the brand is not yet listed.
     * Returns false only when the brand is not found or is soft-deleted.
     */
    public function setKnifeBrandVisibility_CC(int $brandId, bool $visible): bool
    {
        $stmtBrand = $this->db_obj->prepare(
            "SELECT id FROM brands WHERE id = ? AND del = '0' LIMIT 1"
        );
        $stmtBrand->execute([$brandId]);
        if ($stmtBrand->fetchColumn() === false) {
            return false;
        }

        $stmtChk = $this->db_obj->prepare(
            'SELECT brands_id FROM knife_menu_brand WHERE brands_id = ? LIMIT 1'
        );
        $stmtChk->execute([$brandId]);
        $exists = ($stmtChk->fetchColumn() !== false);

        if ($visible) {
            if ($exists) {
                $this->db_obj->prepare(
                    'UPDATE knife_menu_brand SET is_visible = 1 WHERE brands_id = ?'
                )->execute([$brandId]);
            } else {
                $maxOrder = (int)$this->db_obj->query(
                    'SELECT COALESCE(MAX(sort_order), 0) FROM knife_menu_brand'
                )->fetchColumn();
                $this->db_obj->prepare(
                    'INSERT INTO knife_menu_brand (brands_id, sort_order, is_visible) VALUES (?, ?, 1)'
                )->execute([$brandId, $maxOrder + 10]);
            }
        } else {
            if ($exists) {
                $this->db_obj->prepare(
                    'UPDATE knife_menu_brand SET is_visible = 0 WHERE brands_id = ?'
                )->execute([$brandId]);
            }
        }

        return true;
    }

    /**
     * Hide a brand from knife_menu_brand when it is soft-deleted.
     * Called from brands-edit-save.php after softDeleteBrand_CC().
     */
    public function hideDeletedBrandFromKnifeMenu_CC(int $brandId): void
    {
        $this->db_obj->prepare(
            'UPDATE knife_menu_brand SET is_visible = 0 WHERE brands_id = ?'
        )->execute([$brandId]);
    }

    /**
     * Get the min and max price of visible products in a category.
     * Returns ['min' => float, 'max' => float].
     */
    public function getPriceRangeInCategory_CC(int $catId): array
    {
        $lang = defined('SITE_LANG') ? SITE_LANG : 'en';
        $sql  = $this->db_obj->prepare(
            "SELECT MIN(it.price), MAX(it.price)
             FROM items_main AS im
             INNER JOIN item_translations AS it
                 ON it.item_id = im.id AND it.lang = '{$lang}'
             INNER JOIN files AS f
                 ON im.id = f.id_items AND f.application = 'miniPic'
             WHERE im.category = ?
               AND im.unvisible = 0
               AND it.is_active = 1
               AND it.price > 0"
        );
        $sql->bindValue(1, $catId, PDO::PARAM_INT);
        $sql->execute();
        $row = $sql->fetch(PDO::FETCH_NUM);
        return [
            'min' => (float)($row[0] ?? 0),
            'max' => (float)($row[1] ?? 9999),
        ];
    }

    /**
     * Returns distinct origin filter values that have at least one active item in $catId.
     * Used to populate the Country of Origin checkbox panel.
     */
    public function getOriginFilterValuesInCategory_CC(int $catId): array
    {
        $lang    = defined('SITE_LANG') ? SITE_LANG : 'en';
        $nameCol = 'name_' . $lang;
        $stmt = $this->db_obj->prepare(
            "SELECT DISTINCT fv.id, fv.{$nameCol} AS name
             FROM filter_values fv
             JOIN filter_groups fg ON fg.id = fv.group_id
                 AND fg.code = 'origin' AND fg.category_id = ?
             JOIN item_filter_map fm ON fm.filter_value_id = fv.id
             JOIN items_main im      ON im.id = fm.item_id
                 AND im.category = ? AND im.unvisible = 0
             JOIN item_translations it ON it.item_id = im.id
                 AND it.lang = '{$lang}' AND it.is_active = 1
             WHERE fv.is_active = 1
             ORDER BY fv.name_en"
        );
        $stmt->bindValue(1, $catId, PDO::PARAM_INT);
        $stmt->bindValue(2, $catId, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Returns MIN/MAX ranges for blade_length_mm, overall_length_mm and weight_g
     * across active items in $catId that have knife spec data.
     *
     * @return array{blade_min: float, blade_max: float, overall_min: float, overall_max: float, weight_min: float, weight_max: float}
     */
    public function getKnifeSpecRangesInCategory_CC(int $catId): array
    {
        $lang = defined('SITE_LANG') ? SITE_LANG : 'en';
        $stmt = $this->db_obj->prepare(
            "SELECT
                 COALESCE(MIN(s.blade_length_mm),   0)    AS blade_min,
                 COALESCE(MAX(s.blade_length_mm),   999)  AS blade_max,
                 COALESCE(MIN(s.overall_length_mm), 0)    AS overall_min,
                 COALESCE(MAX(s.overall_length_mm), 999)  AS overall_max,
                 COALESCE(MIN(s.weight_g),          0)    AS weight_min,
                 COALESCE(MAX(s.weight_g),          9999) AS weight_max
             FROM item_knife_specs s
             JOIN items_main im ON im.id = s.item_id
                 AND im.category = ? AND im.unvisible = 0
             JOIN item_translations it ON it.item_id = im.id
                 AND it.lang = '{$lang}' AND it.is_active = 1"
        );
        $stmt->bindValue(1, $catId, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: [
            'blade_min' => 0, 'blade_max' => 999,
            'overall_min' => 0, 'overall_max' => 999,
            'weight_min' => 0, 'weight_max' => 9999,
        ];
    }

    /**
     * Build the WHERE clause string and bound-parameter list for multi-filter queries.
     * Internal helper shared by countItemsByMultiFilter_CC and getItemsByMultiFilter_CC.
     *
     * Dimensions combine with AND; values within a dimension combine with OR (IN clause).
     *
     * @param int[]      $brandIds      Brand IDs (empty = all brands)
     * @param int[]      $steelValueIds Filter-value IDs for blade-steel (empty = all)
     * @param float|null $priceMin      Lower price bound (null = no limit)
     * @param float|null $priceMax      Upper price bound (null = no limit)
     * @param int[]      $originIds     Filter-value IDs for origin group (empty = all)
     * @param float|null $bladeMin      Min blade_length_mm (null = no limit)
     * @param float|null $bladeMax      Max blade_length_mm (null = no limit)
     * @param float|null $overallMin    Min overall_length_mm (null = no limit)
     * @param float|null $overallMax    Max overall_length_mm (null = no limit)
     * @param float|null $weightMin     Min weight_g (null = no limit)
     * @param float|null $weightMax     Max weight_g (null = no limit)
     * @return array{0: string, 1: list<array{0: mixed, 1: int}>}
     */
    private function buildMultiFilterWhere_CC(
        int    $catId,
        array  $brandIds,
        array  $steelValueIds,
        ?float $priceMin,
        ?float $priceMax,
        array  $originIds   = [],
        ?float $bladeMin    = null,
        ?float $bladeMax    = null,
        ?float $overallMin  = null,
        ?float $overallMax  = null,
        ?float $weightMin   = null,
        ?float $weightMax   = null,
        ?array $filterContext = null
    ): array {
        $lang   = defined('SITE_LANG') ? SITE_LANG : 'en';
        $where  = ["im.category = ?", "im.unvisible = 0", "it.is_active = 1"];
        $params = [[$catId, PDO::PARAM_INT]];

        if (!empty($brandIds)) {
            $ph      = implode(',', array_fill(0, count($brandIds), '?'));
            $where[] = "im.brand IN ({$ph})";
            foreach ($brandIds as $id) {
                $params[] = [(int)$id, PDO::PARAM_INT];
            }
        }

        if (!empty($steelValueIds)) {
            $ph      = implode(',', array_fill(0, count($steelValueIds), '?'));
            $where[] = "im.id IN (SELECT item_id FROM item_filter_map WHERE filter_value_id IN ({$ph}))";
            foreach ($steelValueIds as $id) {
                $params[] = [(int)$id, PDO::PARAM_INT];
            }
        }

        if (!empty($originIds)) {
            $ph      = implode(',', array_fill(0, count($originIds), '?'));
            $where[] = "im.id IN (SELECT item_id FROM item_filter_map WHERE filter_value_id IN ({$ph}))";
            foreach ($originIds as $id) {
                $params[] = [(int)$id, PDO::PARAM_INT];
            }
        }

        if ($priceMin !== null) {
            $where[]  = "it.price >= ?";
            $params[] = [$priceMin, PDO::PARAM_STR];
        }
        if ($priceMax !== null) {
            $where[]  = "it.price <= ?";
            $params[] = [$priceMax, PDO::PARAM_STR];
        }

        // Knife spec range filters — use IN subquery against item_knife_specs
        if ($bladeMin !== null || $bladeMax !== null) {
            $cond = [];
            if ($bladeMin !== null) { $cond[] = 'blade_length_mm >= ?'; $params[] = [$bladeMin, PDO::PARAM_STR]; }
            if ($bladeMax !== null) { $cond[] = 'blade_length_mm <= ?'; $params[] = [$bladeMax, PDO::PARAM_STR]; }
            $where[] = 'im.id IN (SELECT item_id FROM item_knife_specs WHERE ' . implode(' AND ', $cond) . ')';
        }
        if ($overallMin !== null || $overallMax !== null) {
            $cond = [];
            if ($overallMin !== null) { $cond[] = 'overall_length_mm >= ?'; $params[] = [$overallMin, PDO::PARAM_STR]; }
            if ($overallMax !== null) { $cond[] = 'overall_length_mm <= ?'; $params[] = [$overallMax, PDO::PARAM_STR]; }
            $where[] = 'im.id IN (SELECT item_id FROM item_knife_specs WHERE ' . implode(' AND ', $cond) . ')';
        }
        if ($weightMin !== null || $weightMax !== null) {
            $cond = [];
            if ($weightMin !== null) { $cond[] = 'weight_g >= ?'; $params[] = [$weightMin, PDO::PARAM_STR]; }
            if ($weightMax !== null) { $cond[] = 'weight_g <= ?'; $params[] = [$weightMax, PDO::PARAM_STR]; }
            $where[] = 'im.id IN (SELECT item_id FROM item_knife_specs WHERE ' . implode(' AND ', $cond) . ')';
        }

        // Layer filterContext constraints so multi-filter works within a filtered URL
        // e.g. /knives/shop/new-arrivals — filter only within that subset
        if ($filterContext !== null) {
            $mode = $filterContext['mode'];
            if ($mode === 'filter') {
                $where[]  = "im.id IN (SELECT item_id FROM item_filter_map WHERE filter_value_id = ?)";
                $params[] = [(int)$filterContext['value']['id'], PDO::PARAM_INT];
            } elseif ($mode === 'brand') {
                $where[]  = "im.brand = ?";
                $params[] = [(int)$filterContext['brand']['id'], PDO::PARAM_INT];
            } elseif ($mode === 'shop') {
                $shopSlug = $filterContext['value']['slug'];
                // Both the English and the Bulgarian slugs (.bg)
                if (in_array($shopSlug, ['best-sellers', 'nai-prodavani'], true)) {
                    $where[] = "it.bestsellers = 1";
                } elseif (in_array($shopSlug, ['featured', 'preporychani'], true)) {
                    $where[] = "it.recommended = 1";
                } elseif (in_array($shopSlug, ['new-arrivals', 'novi-artikuli'], true)) {
                    $where[]  = "im.id IN (SELECT na.id FROM (
                                     SELECT im2.id FROM items_main AS im2
                                     INNER JOIN item_translations AS it2
                                         ON it2.item_id = im2.id AND it2.lang = '{$lang}'
                                     WHERE im2.category = ? AND im2.unvisible = 0 AND it2.is_active = 1
                                     ORDER BY im2.id DESC LIMIT 72
                                 ) AS na)";
                    $params[] = [$catId, PDO::PARAM_INT];
                }
            } elseif ($mode === 'price') {
                if ($filterContext['price_min'] !== null) {
                    $where[]  = "it.price >= ?";
                    $params[] = [$filterContext['price_min'], PDO::PARAM_STR];
                }
                if ($filterContext['price_max'] !== null) {
                    $where[]  = "it.price <= ?";
                    $params[] = [$filterContext['price_max'], PDO::PARAM_STR];
                }
            }
        }

        return [implode(' AND ', $where), $params];
    }

    /**
     * Count visible items matching optional multi-dimension filter criteria.
     * Empty arrays or null = no filter on that dimension (all items pass).
     */
    public function countItemsByMultiFilter_CC(
        int    $catId,
        array  $brandIds,
        array  $steelValueIds,
        ?float $priceMin,
        ?float $priceMax,
        array  $originIds   = [],
        ?float $bladeMin    = null,
        ?float $bladeMax    = null,
        ?float $overallMin  = null,
        ?float $overallMax  = null,
        ?float $weightMin   = null,
        ?float $weightMax   = null,
        ?array $filterContext = null
    ): int {
        $lang = defined('SITE_LANG') ? SITE_LANG : 'en';
        [$whereSql, $params] = $this->buildMultiFilterWhere_CC(
            $catId, $brandIds, $steelValueIds, $priceMin, $priceMax,
            $originIds, $bladeMin, $bladeMax, $overallMin, $overallMax, $weightMin, $weightMax,
            $filterContext
        );
        $stmt = $this->db_obj->prepare(
            "SELECT COUNT(DISTINCT im.id)
             FROM items_main AS im
             INNER JOIN item_translations AS it
                 ON it.item_id = im.id AND it.lang = '{$lang}'
             INNER JOIN files AS f
                 ON im.id = f.id_items AND f.application = 'miniPic'
             WHERE {$whereSql}"
        );
        foreach ($params as $i => [$val, $type]) {
            $stmt->bindValue($i + 1, $val, $type);
        }
        $stmt->execute();
        return (int)$stmt->fetchColumn();
    }

    /**
     * Get paginated visible items matching optional multi-dimension filter criteria.
     * See countItemsByMultiFilter_CC for parameter details.
     */
    public function getItemsByMultiFilter_CC(
        int    $catId,
        array  $brandIds,
        array  $steelValueIds,
        ?float $priceMin,
        ?float $priceMax,
        int    $limit       = 24,
        int    $offset      = 0,
        array  $originIds   = [],
        ?float $bladeMin    = null,
        ?float $bladeMax    = null,
        ?float $overallMin  = null,
        ?float $overallMax  = null,
        ?float $weightMin   = null,
        ?float $weightMax   = null,
        ?array $filterContext = null
    ): array {
        $lang        = defined('SITE_LANG') ? SITE_LANG : 'en';
        $menuSlugCol = self::langCols_CC()['slug'];
        [$whereSql, $params] = $this->buildMultiFilterWhere_CC(
            $catId, $brandIds, $steelValueIds, $priceMin, $priceMax,
            $originIds, $bladeMin, $bladeMax, $overallMin, $overallMax, $weightMin, $weightMax,
            $filterContext
        );

        $stmt = $this->db_obj->prepare(
            "SELECT im.id,
                    it.name,
                    it.price,
                    b.name AS brand_name,
                    it.url,
                    f.file_name,
                    im.ready,
                    m.{$menuSlugCol} AS category_name,
                    im.preorder_date
             FROM items_main AS im
             INNER JOIN item_translations AS it
                 ON it.item_id = im.id AND it.lang = '{$lang}'
             INNER JOIN brands AS b ON im.brand = b.id
             INNER JOIN files AS f  ON im.id = f.id_items AND f.application = 'miniPic'
             LEFT JOIN menu AS m    ON im.category = m.id
             WHERE {$whereSql}
             ORDER BY im.id DESC
             LIMIT ? OFFSET ?"
        );
        foreach ($params as $i => [$val, $type]) {
            $stmt->bindValue($i + 1, $val, $type);
        }
        $nextIdx = count($params) + 1;
        $stmt->bindValue($nextIdx,     $limit,  PDO::PARAM_INT);
        $stmt->bindValue($nextIdx + 1, $offset, PDO::PARAM_INT);
        $stmt->execute();

        $items = [];
        foreach ($stmt as $row) {
            $items[] = [
                'id'            => $row[0],
                'name'          => $row[1],
                'price'         => (float)$row[2],
                'brand'         => $row[3],
                'url'           => $row[4],
                'pic'           => $row[5],
                'ready'         => (int)$row[6],
                'category_name' => (string)($row[7] ?? ''),
                'preorder_date' => self::activePreorderDate_CC($row[8] ?? null),
            ];
        }
        return $items;
    }

    /**
     * Count new arrivals — capped at the last 72 items added (by id DESC), all categories.
     */
    public function countAllNewArrivalsItems_CC(): int
    {
        $lang = defined('SITE_LANG') ? SITE_LANG : 'en';
        $sql  = $this->db_obj->prepare(
            "SELECT COUNT(*) FROM (
                 SELECT im.id
                 FROM items_main AS im
                 INNER JOIN item_translations AS it
                     ON it.item_id = im.id AND it.lang = '{$lang}'
                 INNER JOIN files AS f
                     ON im.id = f.id_items AND f.application = 'miniPic'
                 WHERE im.unvisible = 0
                   AND it.is_active = 1
                 ORDER BY im.id DESC
                 LIMIT 72
             ) AS na"
        );
        $sql->execute();
        return (int)$sql->fetchColumn();
    }

    /**
     * Paginated new arrivals — last 72 items added (by id DESC), all categories.
     */
    public function getAllNewArrivalsItems_CC(int $limit = 24, int $offset = 0): array
    {
        $lang        = defined('SITE_LANG') ? SITE_LANG : 'en';
        $menuSlugCol = self::langCols_CC()['slug'];
        $sql = $this->db_obj->prepare(
            "SELECT na.id,
                    na.name,
                    na.price,
                    b.name AS brand_name,
                    na.url,
                    f.file_name,
                    na.ready,
                    m.{$menuSlugCol} AS category_name,
                    na.preorder_date
             FROM (
                 SELECT im2.id, it2.name, it2.price, it2.url, im2.ready, im2.preorder_date, im2.brand, im2.category
                 FROM items_main AS im2
                 INNER JOIN item_translations AS it2
                     ON it2.item_id = im2.id AND it2.lang = '{$lang}'
                 WHERE im2.unvisible = 0 AND it2.is_active = 1
                 ORDER BY im2.id DESC
                 LIMIT 72
             ) AS na
             INNER JOIN brands AS b ON na.brand = b.id
             INNER JOIN files AS f  ON na.id = f.id_items AND f.application = 'miniPic'
             LEFT JOIN menu AS m    ON na.category = m.id
             ORDER BY na.id DESC
             LIMIT ? OFFSET ?"
        );
        $sql->bindValue(1, $limit,  PDO::PARAM_INT);
        $sql->bindValue(2, $offset, PDO::PARAM_INT);
        $sql->execute();
        $items = [];
        foreach ($sql as $row) {
            $items[] = [
                'id'            => $row[0],
                'name'          => $row[1],
                'price'         => (float)$row[2],
                'brand'         => $row[3],
                'url'           => $row[4],
                'pic'           => $row[5],
                'ready'         => (int)$row[6],
                'category_name' => (string)($row[7] ?? ''),
                'preorder_date' => self::activePreorderDate_CC($row[8] ?? null),
            ];
        }
        return $items;
    }

    /**
     * Count all visible bestseller items across all categories.
     */
    public function countAllBestsellersItems_CC(): int
    {
        $lang = defined('SITE_LANG') ? SITE_LANG : 'en';
        $sql  = $this->db_obj->prepare(
            "SELECT COUNT(*)
             FROM items_main AS im
             INNER JOIN item_translations AS it
                 ON it.item_id = im.id AND it.lang = '{$lang}'
             INNER JOIN files AS f
                 ON im.id = f.id_items AND f.application = 'miniPic'
             WHERE it.bestsellers = 1
               AND im.unvisible = 0
               AND it.is_active = 1"
        );
        $sql->execute();
        return (int)$sql->fetchColumn();
    }

    /**
     * Paginated bestseller items across all categories.
     */
    public function getAllBestsellersItems_CC(int $limit = 24, int $offset = 0): array
    {
        $lang        = defined('SITE_LANG') ? SITE_LANG : 'en';
        $menuSlugCol = self::langCols_CC()['slug'];
        $sql = $this->db_obj->prepare(
            "SELECT im.id,
                    it.name,
                    it.price,
                    b.name AS brand_name,
                    it.url,
                    f.file_name,
                    im.ready,
                    m.{$menuSlugCol} AS category_name,
                    im.preorder_date
             FROM items_main AS im
             INNER JOIN item_translations AS it
                 ON it.item_id = im.id AND it.lang = '{$lang}'
             INNER JOIN brands AS b ON im.brand = b.id
             INNER JOIN files AS f
                 ON im.id = f.id_items AND f.application = 'miniPic'
             LEFT JOIN menu AS m ON im.category = m.id
             WHERE it.bestsellers = 1
               AND im.unvisible = 0
               AND it.is_active = 1
             ORDER BY im.id DESC
             LIMIT ? OFFSET ?"
        );
        $sql->bindValue(1, $limit,  PDO::PARAM_INT);
        $sql->bindValue(2, $offset, PDO::PARAM_INT);
        $sql->execute();
        $items = [];
        foreach ($sql as $row) {
            $items[] = [
                'id'            => $row[0],
                'name'          => $row[1],
                'price'         => (float)$row[2],
                'brand'         => $row[3],
                'url'           => $row[4],
                'pic'           => $row[5],
                'ready'         => (int)$row[6],
                'category_name' => (string)($row[7] ?? ''),
                'preorder_date' => self::activePreorderDate_CC($row[8] ?? null),
            ];
        }
        return $items;
    }

    /**
     * Count all visible recommended items across all categories.
     */
    public function countAllFeaturedItems_CC(): int
    {
        $lang = defined('SITE_LANG') ? SITE_LANG : 'en';
        $sql  = $this->db_obj->prepare(
            "SELECT COUNT(*)
             FROM items_main AS im
             INNER JOIN item_translations AS it
                 ON it.item_id = im.id AND it.lang = '{$lang}'
             INNER JOIN files AS f
                 ON im.id = f.id_items AND f.application = 'miniPic'
             WHERE it.recommended = 1
               AND im.unvisible = 0
               AND it.is_active = 1"
        );
        $sql->execute();
        return (int)$sql->fetchColumn();
    }

    /**
     * Paginated recommended items across all categories.
     */
    public function getAllFeaturedItems_CC(int $limit = 24, int $offset = 0): array
    {
        $lang        = defined('SITE_LANG') ? SITE_LANG : 'en';
        $menuSlugCol = self::langCols_CC()['slug'];
        $sql = $this->db_obj->prepare(
            "SELECT im.id,
                    it.name,
                    it.price,
                    b.name AS brand_name,
                    it.url,
                    f.file_name,
                    im.ready,
                    m.{$menuSlugCol} AS category_name,
                    im.preorder_date
             FROM items_main AS im
             INNER JOIN item_translations AS it
                 ON it.item_id = im.id AND it.lang = '{$lang}'
             INNER JOIN brands AS b ON im.brand = b.id
             INNER JOIN files AS f
                 ON im.id = f.id_items AND f.application = 'miniPic'
             LEFT JOIN menu AS m ON im.category = m.id
             WHERE it.recommended = 1
               AND im.unvisible = 0
               AND it.is_active = 1
             ORDER BY it.update_time DESC, im.id DESC
             LIMIT ? OFFSET ?"
        );
        $sql->bindValue(1, $limit,  PDO::PARAM_INT);
        $sql->bindValue(2, $offset, PDO::PARAM_INT);
        $sql->execute();
        $items = [];
        foreach ($sql as $row) {
            $items[] = [
                'id'            => $row[0],
                'name'          => $row[1],
                'price'         => (float)$row[2],
                'brand'         => $row[3],
                'url'           => $row[4],
                'pic'           => $row[5],
                'ready'         => (int)$row[6],
                'category_name' => (string)($row[7] ?? ''),
                'preorder_date' => self::activePreorderDate_CC($row[8] ?? null),
            ];
        }
        return $items;
    }

    /**
     * Number of visible items on pre-order (preorder_date today or later, the only rule).
     */
    public function countPreorderItems_CC(): int
    {
        $lang = defined('SITE_LANG') ? SITE_LANG : 'en';
        $sql  = $this->db_obj->prepare(
            "SELECT COUNT(*)
             FROM items_main AS im
             INNER JOIN item_translations AS it
                 ON it.item_id = im.id AND it.lang = '{$lang}'
             INNER JOIN files AS f
                 ON im.id = f.id_items AND f.application = 'miniPic'
             WHERE im.preorder_date >= CURDATE()
               AND im.unvisible = 0
               AND it.is_active = 1"
        );
        $sql->execute();
        return (int)$sql->fetchColumn();
    }

    /**
     * Paginated items on pre-order, the nearest date first. Same row shape as getAllFeaturedItems_CC().
     */
    public function getPreorderItems_CC(int $limit = 24, int $offset = 0): array
    {
        $lang        = defined('SITE_LANG') ? SITE_LANG : 'en';
        $menuSlugCol = self::langCols_CC()['slug'];
        $sql = $this->db_obj->prepare(
            "SELECT im.id,
                    it.name,
                    it.price,
                    b.name AS brand_name,
                    it.url,
                    f.file_name,
                    im.ready,
                    m.{$menuSlugCol} AS category_name,
                    im.preorder_date
             FROM items_main AS im
             INNER JOIN item_translations AS it
                 ON it.item_id = im.id AND it.lang = '{$lang}'
             INNER JOIN brands AS b ON im.brand = b.id
             INNER JOIN files AS f
                 ON im.id = f.id_items AND f.application = 'miniPic'
             LEFT JOIN menu AS m ON im.category = m.id
             WHERE im.preorder_date >= CURDATE()
               AND im.unvisible = 0
               AND it.is_active = 1
             ORDER BY im.preorder_date ASC, im.id DESC
             LIMIT ? OFFSET ?"
        );
        $sql->bindValue(1, $limit,  PDO::PARAM_INT);
        $sql->bindValue(2, $offset, PDO::PARAM_INT);
        $sql->execute();
        $items = [];
        foreach ($sql as $row) {
            $items[] = [
                'id'            => $row[0],
                'name'          => $row[1],
                'price'         => (float)$row[2],
                'brand'         => $row[3],
                'url'           => $row[4],
                'pic'           => $row[5],
                'ready'         => (int)$row[6],
                'category_name' => (string)($row[7] ?? ''),
                'preorder_date' => self::activePreorderDate_CC($row[8] ?? null),
            ];
        }
        return $items;
    }

    /**
     * Live site-wide search across products, pages and stories.
     * Returns up to $limit results merged from three queries, sorted by relevance.
     *
     * @param  string $term   Raw search term (min 4 chars expected by caller)
     * @param  int    $limit  Max total results to return
     * @return array  Each row: [type, name, url, img, score]
     *                type: 'item' | 'page' | 'story'
     */
    // ══════════════════════════════════════════════════════════════════════════
    // WMS Admin Methods (_CC)
    // ══════════════════════════════════════════════════════════════════════════

    /**
     * Transliterate a Cyrillic string to Latin for slug generation.
     * Used internally by generateSlugFromName_CC.
     */
    private function transliterateBg_CC(string $text): string
    {
        $map = [
            'а'=>'a','б'=>'b','в'=>'v','г'=>'g','д'=>'d','е'=>'e','ж'=>'zh',
            'з'=>'z','и'=>'i','й'=>'y','к'=>'k','л'=>'l','м'=>'m','н'=>'n',
            'о'=>'o','п'=>'p','р'=>'r','с'=>'s','т'=>'t','у'=>'u','ф'=>'f',
            'х'=>'h','ц'=>'ts','ч'=>'ch','ш'=>'sh','щ'=>'sht','ъ'=>'a',
            'ь'=>'','ю'=>'yu','я'=>'ya',
            'А'=>'A','Б'=>'B','В'=>'V','Г'=>'G','Д'=>'D','Е'=>'E','Ж'=>'Zh',
            'З'=>'Z','И'=>'I','Й'=>'Y','К'=>'K','Л'=>'L','М'=>'M','Н'=>'N',
            'О'=>'O','П'=>'P','Р'=>'R','С'=>'S','Т'=>'T','У'=>'U','Ф'=>'F',
            'Х'=>'H','Ц'=>'Ts','Ч'=>'Ch','Ш'=>'Sh','Щ'=>'Sht','Ъ'=>'A',
            'Ь'=>'','Ю'=>'Yu','Я'=>'Ya',
        ];
        return strtr($text, $map);
    }

    /**
     * Build a clean URL slug from a product name (supports BG Cyrillic and Latin).
     * Public version of the legacy private buildURL().
     *
     * @param  string $name  Product name (any language)
     * @return string        URL-safe slug
     */
    public function generateSlugFromName_CC(string $name): string
    {
        $slug = $this->transliterateBg_CC($name);
        $slug = mb_strtolower($slug, 'UTF-8');
        $slug = preg_replace('/[^a-z0-9\-]+/', '-', $slug) ?? $slug;
        $slug = preg_replace('/-{2,}/', '-', $slug) ?? $slug;
        $slug = trim($slug, '-');
        return $slug ?: 'item';
    }

    /**
     * Generate a unique slug for item_translations ensuring no collision on (lang, url).
     * Appends -2, -3 … if the base slug is already taken.
     *
     * @param  string   $name          Product name
     * @param  string   $lang          Language code ('bg' | 'en')
     * @param  int|null $excludeItemId item_id to exclude from collision check (for updates)
     * @return string
     */
    public function generateUniqueSlug_CC(string $name, string $lang, ?int $excludeItemId = null): string
    {
        $base = $this->generateSlugFromName_CC($name);
        $candidate = $base;
        $counter   = 2;

        while (true) {
            $sql = "SELECT 1 FROM item_translations WHERE lang = ? AND url = ?";
            $params = [$lang, $candidate];
            if ($excludeItemId !== null) {
                $sql    .= " AND item_id != ?";
                $params[] = $excludeItemId;
            }
            $stmt = $this->db_obj->prepare($sql);
            $stmt->execute($params);
            if (!$stmt->fetchColumn()) {
                return $candidate;
            }
            $candidate = $base . '-' . $counter;
            $counter++;
        }
    }

    /**
     * Strip HTML tags from editor text and return plain text for plain_text column.
     * Reuses the logic used in pages_save workflows.
     *
     * @param  string $html  Raw HTML from CKEditor
     * @return string        Plain text (no tags)
     */
    public function stripToPlainText_CC(string $html): string
    {
        // Decode HTML entities first
        $text = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        // Replace block-level tags with spaces to keep word separation
        $text = preg_replace('/<\/(p|div|li|h[1-6]|br|tr|td)>/i', ' ', $text) ?? $text;
        // Remove all remaining tags
        $text = strip_tags($text);
        // Collapse multiple spaces / newlines
        $text = preg_replace('/\s+/', ' ', $text) ?? $text;
        return trim($text);
    }

    /**
     * Search products for the WMS admin panel.
     * Searches items_main.code and item_translations.name (both BG and EN).
     * Excludes soft-deleted items (unvisible = 1).
     * Returns results ordered by relevance (exact code match first, then name).
     *
     * @param  string $term   Search term (min 2 chars)
     * @param  int    $limit  Max results
     * @return array  Each row: id, code, name_bg, name_en, file_name, ready
     */
    public function searchItemsWms_CC(string $term, int $limit = 15): array
    {
        $like = '%' . $term . '%';
        $stmt = $this->db_obj->prepare(
            "SELECT
                im.id,
                im.code,
                im.ready,
                f.file_name,
                bg.name  AS name_bg,
                en.name  AS name_en
             FROM items_main AS im
             LEFT JOIN item_translations AS bg
                 ON bg.item_id = im.id AND bg.lang = 'bg'
             LEFT JOIN item_translations AS en
                 ON en.item_id = im.id AND en.lang = 'en'
             LEFT JOIN files AS f
                 ON f.id_items = im.id AND f.application = 'miniPic'
             WHERE im.unvisible = 0
               AND (
                   im.code    LIKE ?
                   OR bg.name LIKE ?
                   OR en.name LIKE ?
               )
             ORDER BY
                 CASE WHEN im.code = ? THEN 0 ELSE 1 END,
                 im.id DESC
             LIMIT ?"
        );
        $stmt->bindValue(1, $like,  PDO::PARAM_STR);
        $stmt->bindValue(2, $like,  PDO::PARAM_STR);
        $stmt->bindValue(3, $like,  PDO::PARAM_STR);
        $stmt->bindValue(4, $term,  PDO::PARAM_STR);
        $stmt->bindValue(5, $limit, PDO::PARAM_INT);
        $stmt->execute();

        $results = [];
        foreach ($stmt as $row) {
            $results[] = [
                'id'       => (int)$row['id'],
                'code'     => (string)$row['code'],
                'ready'    => (int)($row['ready'] ?? 0),
                'file_name'=> (string)($row['file_name'] ?? ''),
                'name_bg'  => (string)($row['name_bg'] ?? ''),
                'name_en'  => (string)($row['name_en'] ?? ''),
            ];
        }
        return $results;
    }

    /**
     * Insert a new row into items_main.
     * Returns the new auto-increment id on success, false on failure.
     *
     * @param  array $data Keys: code, category, brand, ready, position, preorder_date (Y-m-d or null)
     * @return int|false  Auto-increment id on success, false on failure.
     */
    public function insertItemMain_CC(array $data)
    {
        $stmt = $this->db_obj->prepare(
            "INSERT INTO items_main (code, category, brand, ready, preorder_date, position, unvisible, created_at)
             VALUES (:code, :category, :brand, :ready, :preorder, :position, 0, UTC_TIMESTAMP())"
        );
        $ok = $stmt->execute([
            ':code'     => $data['code'],
            ':category' => (int)$data['category'],
            ':brand'    => isset($data['brand']) && $data['brand'] !== '' ? (int)$data['brand'] : null,
            ':ready'    => (int)($data['ready'] ?? 0),
            ':preorder' => $data['preorder_date'] ?? null,
            ':position' => isset($data['position']) && $data['position'] !== '' ? (int)$data['position'] : null,
        ]);
        if (!$ok) {
            return false;
        }
        $id = (int)$this->db_obj->lastInsertId();
        // Create OS directory for item images
        $dir = $_SERVER['DOCUMENT_ROOT'] . "/items_pic/{$id}";
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $id;
    }

    /**
     * Update an existing row in items_main.
     *
     * @param  int   $id   items_main.id
     * @param  array $data Keys: code, category, brand, ready, position
     * @return bool
     */
    public function updateItemMain_CC(int $id, array $data): bool
    {
        $stmt = $this->db_obj->prepare(
            "UPDATE items_main
             SET code     = :code,
                 category = :category,
                 brand    = :brand,
                 ready    = :ready,
                 preorder_date = :preorder,
                 position = :position
             WHERE id = :id"
        );
        return $stmt->execute([
            ':code'     => $data['code'],
            ':category' => (int)$data['category'],
            ':brand'    => isset($data['brand']) && $data['brand'] !== '' ? (int)$data['brand'] : null,
            ':ready'    => (int)($data['ready'] ?? 0),
            ':preorder' => $data['preorder_date'] ?? null,
            ':position' => isset($data['position']) && $data['position'] !== '' ? (int)$data['position'] : null,
            ':id'       => $id,
        ]);
    }

    /**
     * A pre-order date from a form: empty or invalid -> null, otherwise the date as Y-m-d.
     * The date is not checked against today (an old date simply means "not on pre-order").
     */
    public function normalizePreorderDate_CC(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value ? $value : null;
    }

    /**
     * Insert or update a row in item_translations.
     * On duplicate key (item_id, lang) it updates all mutable columns.
     *
     * @param  int    $itemId
     * @param  string $lang
     * @param  array  $data  Keys: name, description, text, plain_text, url, price,
     *                        recommended, bestsellers, is_active
     * @return bool
     */
    public function upsertItemTranslation_CC(int $itemId, string $lang, array $data): bool
    {
        $now = date('Y-m-d H:i:s');
        $stmt = $this->db_obj->prepare(
            "INSERT INTO item_translations
                 (item_id, lang, name, description, text, plain_text, url,
                  price, recommended, bestsellers, is_active, time, update_time)
             VALUES
                 (:item_id, :lang, :name, :description, :text, :plain_text, :url,
                  :price, :recommended, :bestsellers, :is_active, :time, NULL)
             ON DUPLICATE KEY UPDATE
                 name         = VALUES(name),
                 description  = VALUES(description),
                 text         = VALUES(text),
                 plain_text   = VALUES(plain_text),
                 url          = VALUES(url),
                 price        = VALUES(price),
                 recommended  = VALUES(recommended),
                 bestsellers  = VALUES(bestsellers),
                 is_active    = VALUES(is_active),
                 update_time  = :update_time"
        );
        return $stmt->execute([
            ':item_id'     => $itemId,
            ':lang'        => $lang,
            ':name'        => $data['name'],
            ':description' => $data['description'] ?? '',
            ':text'        => $data['text'] ?? '',
            ':plain_text'  => $data['plain_text'] ?? '',
            ':url'         => $data['url'],
            ':price'       => isset($data['price']) && $data['price'] !== '' ? (float)$data['price'] : null,
            ':recommended' => (int)($data['recommended'] ?? 0),
            ':bestsellers' => (int)($data['bestsellers'] ?? 0),
            ':is_active'   => (int)($data['is_active'] ?? 1),
            ':time'        => $now,
            ':update_time' => $now,
        ]);
    }

    /**
     * Save an uploaded file to items_pic/<id>/<filename> and record it in files table.
     * If a record for (id_items, application) already exists it is replaced.
     *
     * @param  int    $itemId
     * @param  string $application  'mainPic' | 'miniPic' | 'pic'
     * @param  string $tmpPath      PHP tmp file path
     * @param  string $fileName     Sanitised target filename
     * @return bool
     */
    public function upsertItemFile_CC(int $itemId, string $application, string $tmpPath, string $fileName): bool
    {
        $dir = $_SERVER['DOCUMENT_ROOT'] . "/items_pic/{$itemId}";
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $dest = $dir . '/' . $fileName;
        if (!move_uploaded_file($tmpPath, $dest)) {
            return false;
        }
        $now  = date('Y-m-d H:i:s');
        // Remove old record for same application (only one mainPic / miniPic per item)
        if (in_array($application, ['mainPic', 'miniPic'], true)) {
            $del = $this->db_obj->prepare(
                "DELETE FROM files WHERE id_items = ? AND application = ?"
            );
            $del->execute([$itemId, $application]);
        }
        $ins = $this->db_obj->prepare(
            "INSERT INTO files (id_items, application, file_name, time)
             VALUES (:id_items, :application, :file_name, :time)"
        );
        return $ins->execute([
            ':id_items'    => $itemId,
            ':application' => $application,
            ':file_name'   => $fileName,
            ':time'        => $now,
        ]);
    }

    /**
     * Insert or replace all YouTube video links for an item.
     * Clears existing 'pic' application videos, then inserts fresh ones.
     *
     * @param  int      $itemId
     * @param  string[] $videoUrls  Array of YouTube URL strings (empty strings are skipped)
     * @return bool
     */
    public function saveItemVideos_CC(int $itemId, array $videoUrls): bool
    {
        $del = $this->db_obj->prepare(
            "DELETE FROM video WHERE id_items = ? AND application = 'pic'"
        );
        $del->execute([$itemId]);

        $ins = $this->db_obj->prepare(
            "INSERT INTO video (id_items, application, file_name, text, time)
             VALUES (:id_items, 'pic', :file_name, NULL, :time)"
        );
        $now = date('Y-m-d H:i:s');
        foreach ($videoUrls as $url) {
            $url = trim($url);
            if ($url === '') {
                continue;
            }
            $ins->execute([
                ':id_items'  => $itemId,
                ':file_name' => $url,
                ':time'      => $now,
            ]);
        }
        return true;
    }

    /**
     * Get all YouTube videos for an item (application = 'pic').
     *
     * @param  int $itemId
     * @return string[]  Array of video URLs
     */
    public function getItemVideos_CC(int $itemId): array
    {
        $stmt = $this->db_obj->prepare(
            "SELECT file_name FROM video WHERE id_items = ? AND application = 'pic' ORDER BY id"
        );
        $stmt->execute([$itemId]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * Get all filter map rows for an item.
     * Each row: ['filter_group_id' => int, 'filter_value_id' => int|null]
     * filter_value_id is null for a group without values (stored as 0, see saveItemFilterMap_CC).
     *
     * @param  int $itemId
     * @return array
     */
    public function getItemFilterMap_CC(int $itemId): array
    {
        $stmt = $this->db_obj->prepare(
            "SELECT filter_group_id, filter_value_id
             FROM item_filter_map
             WHERE item_id = ?"
        );
        $stmt->execute([$itemId]);
        $rows = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $valueId = $row['filter_value_id'] !== null ? (int)$row['filter_value_id'] : 0;
            $rows[] = [
                'filter_group_id' => (int)$row['filter_group_id'],
                'filter_value_id' => $valueId > 0 ? $valueId : null,
            ];
        }
        return $rows;
    }

    /**
     * Replace the full filter map for an item.
     * Each entry in $mappings must have keys: group_id (int), value_id (int|null).
     *
     * A group that has no values (most categories except Knives) is stored with filter_value_id = 0
     * ("the whole group"); the column is NOT NULL. The primary key must be
     * (item_id, filter_group_id, filter_value_id), see migration/sql/05_item_filter_map_pk_CC.sql, so an item
     * can be in several groups without values. Queries that join filter_values never match the 0.
     *
     * @param  int   $itemId
     * @param  array $mappings  e.g. [['group_id'=>3,'value_id'=>12], ['group_id'=>5,'value_id'=>null]]
     * @return bool
     */
    public function saveItemFilterMap_CC(int $itemId, array $mappings): bool
    {
        $del = $this->db_obj->prepare(
            "DELETE FROM item_filter_map WHERE item_id = ?"
        );
        $del->execute([$itemId]);

        if (empty($mappings)) {
            return true;
        }

        // After DELETE above we have a clean slate — plain INSERT is safe.
        // The same (group, value) pair can be posted twice (checkbox + knife autocomplete): insert it once.
        $ins = $this->db_obj->prepare(
            "INSERT INTO item_filter_map (item_id, filter_group_id, filter_value_id)
             VALUES (?, ?, ?)"
        );
        $seen = [];
        foreach ($mappings as $m) {
            $groupId = (int)($m['group_id'] ?? 0);
            if ($groupId <= 0) {
                continue;
            }
            // No value (a group without values) is stored as 0
            $valueId = isset($m['value_id']) && $m['value_id'] !== '' ? max(0, (int)$m['value_id']) : 0;
            $key = $groupId . '/' . $valueId;
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $ins->execute([$itemId, $groupId, $valueId]);
        }
        return true;
    }

    /**
     * Soft-delete an item by setting items_main.unvisible = 1.
     *
     * @param  int $id  items_main.id
     * @return bool
     */
    public function softDeleteItem_CC(int $id): bool
    {
        $stmt = $this->db_obj->prepare(
            "UPDATE items_main SET unvisible = 1 WHERE id = ?"
        );
        return $stmt->execute([$id]);
    }

    /**
     * Variants of an item in the shape the WMS form needs.
     * type 'models': one or more model rows (is_model = 1). A model without sizes (only_model = 1) carries
     * code, price and stock itself and has no rows; a model with sizes has one row per size.
     * type 'simple': one buyable row without a model.
     *
     * @return array{type: string, simple: array{id: int, price: string, stock: int},
     *     models: list<array{id: int, name: string, pic: string, only_model: int, code: string, price: string,
     *     stock: int, rows: list<array{id: int, size: string, code: string, price: string, stock: int}>}>}
     */
    public function getItemVariantsForEdit_CC(int $itemId): array
    {
        $stmt = $this->db_obj->prepare(
            'SELECT id, model_id, is_model, only_model, name, code, size, price, instock, pic_name
             FROM item_variants
             WHERE item_id = :item_id AND unvisible = 0
             ORDER BY id'
        );
        $stmt->execute([':item_id' => $itemId]);

        $models = [];
        $children = [];
        $simple = ['id' => 0, 'price' => '', 'stock' => 0];
        $simpleFound = false;
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            if ((int)$r['is_model'] === 1) {
                $only = (int)$r['only_model'] === 1;
                $models[(int)$r['id']] = [
                    'id'         => (int)$r['id'],
                    'name'       => (string)$r['name'],
                    'pic'        => (string)($r['pic_name'] ?? ''),
                    'only_model' => $only ? 1 : 0,
                    'code'       => $only ? (string)$r['code'] : '',
                    'price'      => $only ? number_format((float)$r['price'], 2, '.', '') : '',
                    'stock'      => $only ? (int)$r['instock'] : 0,
                    'rows'       => [],
                ];
            } elseif ($r['model_id'] !== null) {
                $children[(int)$r['model_id']][] = [
                    'id'    => (int)$r['id'],
                    'size'  => (string)($r['size'] ?? ''),
                    'code'  => (string)$r['code'],
                    'price' => number_format((float)$r['price'], 2, '.', ''),
                    'stock' => (int)$r['instock'],
                ];
            } elseif (!$simpleFound) {
                $simpleFound = true;
                $simple = [
                    'id'    => (int)$r['id'],
                    'price' => number_format((float)$r['price'], 2, '.', ''),
                    'stock' => (int)$r['instock'],
                ];
            }
        }

        foreach ($models as $mid => &$m) {
            $m['rows'] = $children[$mid] ?? [];
        }
        unset($m);

        return [
            'type'   => $models !== [] ? 'models' : 'simple',
            'simple' => $simple,
            'models' => array_values($models),
        ];
    }

    /**
     * Saves the variants of an item from the WMS form (new item and edit use the same code).
     * Call it inside a transaction. POST keys:
     *   variant_type  'simple' | 'models'
     *   simple_id, simple_price, simple_stock                      (simple)
     *   models[k][id|name|pic], models[k][rows][j][id|size|code|price|stock]   (models)
     * A model has models[k][has_sizes] = 0|1; without sizes it is one row (only_model = 1) and the code, price
     * and stock are models[k][code|price|stock]; with sizes they are in models[k][rows][j]. The type of an
     * already saved model cannot be changed.
     * Rows that are not in the form any more are hidden (unvisible = 1), never deleted, because orders may
     * point to them. Afterwards items_main.ready and the item prices are recalculated.
     *
     * The picture of a model is posted either as the name of an already stored picture, or as "new:N" = the
     * N-th file of the additional_pics upload of this request. Upload the pictures first and pass their
     * stored names in $newPicNames (saveItemAdditionalPics_CC()['final']): "new:N" becomes the real name.
     *
     * @param  array $post  $_POST
     * @param  array<int,string> $newPicNames  stored file name by position in the upload
     * @throws InvalidArgumentException with a Bulgarian message when the form data is not valid
     */
    public function saveItemVariantsFromPost_CC(
        int $itemId,
        string $itemCode,
        array $post,
        array $newPicNames = []
    ): void {
        $now = date('Y-m-d H:i:s');

        $stmt = $this->db_obj->prepare(
            'SELECT id, is_model, only_model, model_id FROM item_variants WHERE item_id = :item_id'
        );
        $stmt->execute([':item_id' => $itemId]);
        $existing = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $existing[(int)$r['id']] = $r;
        }
        $keep = [];

        if (($post['variant_type'] ?? 'simple') === 'models') {
            $models = $this->parseVariantModels_CC((array)($post['models'] ?? []));
            foreach ($models as &$mPic) {
                if ($mPic['pic'] !== null && str_starts_with($mPic['pic'], 'new:')) {
                    $pos = (int)substr($mPic['pic'], 4);
                    if (!isset($newPicNames[$pos])) {
                        throw new InvalidArgumentException(
                            "Снимката, избрана за модел \"{$mPic['name']}\", не е качена "
                            . '(проверете размера, размерите в пиксели и формата ѝ).'
                        );
                    }
                    $mPic['pic'] = $newPicNames[$pos];
                }
                if ($mPic['pic'] !== null && mb_strlen($mPic['pic']) > 60) {
                    throw new InvalidArgumentException(
                        "Името на снимката на модел \"{$mPic['name']}\" е по-дълго от 60 символа."
                    );
                }
            }
            unset($mPic);
            foreach ($models as $m) {
                $modelId = ($m['id'] > 0 && isset($existing[$m['id']]) && (int)$existing[$m['id']]['is_model'] === 1)
                    ? $m['id'] : 0;

                // only_model never changes after the row is saved: hide the model and enter it again instead
                if ($modelId > 0 && (int)$existing[$modelId]['only_model'] !== ($m['only_model'] ? 1 : 0)) {
                    throw new InvalidArgumentException(
                        "Моделът \"{$m['name']}\" е записан "
                        . ((int)$existing[$modelId]['only_model'] === 1 ? 'без размери' : 'с размери')
                        . ' и това не може да се променя. Изтрийте модела и го въведете наново.'
                    );
                }

                if ($m['only_model']) {
                    // A model without sizes: one row with its own code, price and stock, never any children
                    $params = [
                        ':name'  => $m['name'],
                        ':code'  => $m['code'],
                        ':price' => $m['price'],
                        ':stock' => $m['stock'],
                        ':pic'   => $m['pic'],
                        ':now'   => $now,
                    ];
                    if ($modelId > 0) {
                        $params[':id'] = $modelId;
                        $this->db_obj->prepare(
                            'UPDATE item_variants
                             SET name = :name, code = :code, price = :price, instock = :stock, pic_name = :pic,
                                 unvisible = 0, update_time = :now
                             WHERE id = :id'
                        )->execute($params);
                    } else {
                        $params[':item_id'] = $itemId;
                        $this->db_obj->prepare(
                            'INSERT INTO item_variants
                                (item_id, name, code, price, instock, pic_name, time, unvisible, is_default,
                                 is_model, only_model)
                             VALUES (:item_id, :name, :code, :price, :stock, :pic, :now, 0, 0, 1, 1)'
                        )->execute($params);
                        $modelId = (int)$this->db_obj->lastInsertId();
                    }
                    $keep[$modelId] = true;
                    continue;
                }

                if ($modelId > 0) {
                    $this->db_obj->prepare(
                        'UPDATE item_variants SET name = :name, pic_name = :pic, unvisible = 0, update_time = :now
                         WHERE id = :id'
                    )->execute([':name' => $m['name'], ':pic' => $m['pic'], ':now' => $now, ':id' => $modelId]);
                } else {
                    $this->db_obj->prepare(
                        "INSERT INTO item_variants
                            (item_id, name, code, price, instock, pic_name, time, unvisible, is_default, is_model)
                         VALUES (:item_id, :name, '', 0, 0, :pic, :now, 0, 0, 1)"
                    )->execute([':item_id' => $itemId, ':name' => $m['name'], ':pic' => $m['pic'], ':now' => $now]);
                    $modelId = (int)$this->db_obj->lastInsertId();
                }
                $keep[$modelId] = true;

                foreach ($m['rows'] as $row) {
                    $params = [
                        ':model_id' => $modelId,
                        ':name'     => $m['name'],
                        ':code'     => $row['code'],
                        ':size'     => $row['size'] !== '' ? $row['size'] : null,
                        ':price'    => $row['price'],
                        ':stock'    => $row['stock'],
                        ':pic'      => $m['pic'],
                        ':now'      => $now,
                    ];
                    if ($row['id'] > 0 && isset($existing[$row['id']]) && (int)$existing[$row['id']]['is_model'] === 0) {
                        $params[':id'] = $row['id'];
                        $this->db_obj->prepare(
                            'UPDATE item_variants
                             SET model_id = :model_id, name = :name, code = :code, size = :size, price = :price,
                                 instock = :stock, pic_name = :pic, is_default = 0, unvisible = 0, update_time = :now
                             WHERE id = :id'
                        )->execute($params);
                        $keep[$row['id']] = true;
                    } else {
                        $params[':item_id'] = $itemId;
                        $this->db_obj->prepare(
                            'INSERT INTO item_variants
                                (item_id, model_id, name, code, size, price, instock, pic_name, time, unvisible,
                                 is_default, is_model)
                             VALUES (:item_id, :model_id, :name, :code, :size, :price, :stock, :pic, :now, 0, 0, 0)'
                        )->execute($params);
                        $keep[(int)$this->db_obj->lastInsertId()] = true;
                    }
                }
            }
        } else {
            $price = $this->parseVariantPrice_CC((string)($post['simple_price'] ?? ''), 'Цена');
            $stock = $this->parseVariantStock_CC((string)($post['simple_stock'] ?? '0'), 'Количество');
            if (mb_strlen($itemCode) > 35) {
                throw new InvalidArgumentException('Кодът на стоката е по-дълъг от 35 символа.');
            }

            // The single row of a simple item: the posted one, else any row without a model
            $rowId = (int)($post['simple_id'] ?? 0);
            if (!isset($existing[$rowId]) || (int)$existing[$rowId]['is_model'] !== 0 || $existing[$rowId]['model_id'] !== null) {
                $rowId = 0;
                foreach ($existing as $id => $r) {
                    if ((int)$r['is_model'] === 0 && $r['model_id'] === null) {
                        $rowId = $id;
                        break;
                    }
                }
            }
            $params = [
                ':code'  => $itemCode,
                ':price' => $price,
                ':stock' => $stock,
                ':now'   => $now,
            ];
            if ($rowId > 0) {
                $params[':id'] = $rowId;
                $this->db_obj->prepare(
                    "UPDATE item_variants
                     SET name = '', code = :code, size = NULL, price = :price, instock = :stock, pic_name = NULL,
                         is_default = 1, unvisible = 0, update_time = :now
                     WHERE id = :id"
                )->execute($params);
                $keep[$rowId] = true;
            } else {
                $params[':item_id'] = $itemId;
                $this->db_obj->prepare(
                    "INSERT INTO item_variants
                        (item_id, name, code, size, price, instock, time, unvisible, is_default, is_model)
                     VALUES (:item_id, '', :code, NULL, :price, :stock, :now, 0, 1, 0)"
                )->execute($params);
                $keep[(int)$this->db_obj->lastInsertId()] = true;
            }
        }

        // Everything else of this item leaves the shop (hidden, not deleted)
        $hide = $this->db_obj->prepare('UPDATE item_variants SET unvisible = 1, update_time = :now WHERE id = :id');
        foreach ($existing as $id => $r) {
            if (!isset($keep[$id])) {
                $hide->execute([':now' => $now, ':id' => $id]);
            }
        }

        $this->recalcItemFromVariants_CC($itemId);
    }

    /**
     * Validates and normalises the models part of the variants form.
     *
     * @param  array $rawModels $_POST['models']
     * @return list<array{id: int, name: string, pic: ?string, only_model: bool, code?: string, price?: string,
     *     stock?: int, rows: list<array{id: int, size: string, code: string, price: string, stock: int}>}>
     * @throws InvalidArgumentException
     */
    private function parseVariantModels_CC(array $rawModels): array
    {
        $models = [];
        $modelNames = [];
        $codes = [];

        foreach ($rawModels as $rawModel) {
            if (!is_array($rawModel)) {
                continue;
            }
            $name = trim((string)($rawModel['name'] ?? ''));
            $pic  = trim((string)($rawModel['pic'] ?? ''));
            if ($name === '') {
                throw new InvalidArgumentException('Всеки модел трябва да има име.');
            }
            if (mb_strlen($name) > 30) {
                throw new InvalidArgumentException("Името на модела \"{$name}\" е по-дълго от 30 символа.");
            }
            if (mb_strlen($pic) > 60) {
                throw new InvalidArgumentException("Името на снимката на модел \"{$name}\" е по-дълго от 60 символа.");
            }
            $nameKey = mb_strtolower($name);
            if (isset($modelNames[$nameKey])) {
                throw new InvalidArgumentException("Моделът \"{$name}\" е въведен два пъти.");
            }
            $modelNames[$nameKey] = true;

            // A model without sizes: the code, price and stock belong to the model itself
            if ((string)($rawModel['has_sizes'] ?? '1') !== '1') {
                $code = trim((string)($rawModel['code'] ?? ''));
                $label = "модел \"{$name}\"";
                if ($code === '') {
                    throw new InvalidArgumentException("Липсва код за {$label}.");
                }
                if (mb_strlen($code) > 35) {
                    throw new InvalidArgumentException("Кодът \"{$code}\" е по-дълъг от 35 символа.");
                }
                if (isset($codes[mb_strtolower($code)])) {
                    throw new InvalidArgumentException("Кодът \"{$code}\" се повтаря в стоката.");
                }
                $codes[mb_strtolower($code)] = true;

                $models[] = [
                    'id'         => (int)($rawModel['id'] ?? 0),
                    'name'       => $name,
                    'pic'        => $pic !== '' ? $pic : null,
                    'only_model' => true,
                    'code'       => $code,
                    'price'      => $this->parseVariantPrice_CC((string)($rawModel['price'] ?? ''), "Цена за {$label}"),
                    'stock'      => $this->parseVariantStock_CC((string)($rawModel['stock'] ?? '0'), "Наличност за {$label}"),
                    'rows'       => [],
                ];
                continue;
            }

            $rows = [];
            $sizes = [];
            foreach ((array)($rawModel['rows'] ?? []) as $rawRow) {
                if (!is_array($rawRow)) {
                    continue;
                }
                $size  = trim((string)($rawRow['size'] ?? ''));
                $code  = trim((string)($rawRow['code'] ?? ''));
                $label = "модел \"{$name}\"" . ($size !== '' ? ", размер \"{$size}\"" : '');
                if ($code === '') {
                    throw new InvalidArgumentException("Липсва код за {$label}.");
                }
                if (mb_strlen($code) > 35) {
                    throw new InvalidArgumentException("Кодът \"{$code}\" е по-дълъг от 35 символа.");
                }
                if (mb_strlen($size) > 10) {
                    throw new InvalidArgumentException("Размерът \"{$size}\" е по-дълъг от 10 символа.");
                }
                if (isset($codes[mb_strtolower($code)])) {
                    throw new InvalidArgumentException("Кодът \"{$code}\" се повтаря в стоката.");
                }
                $codes[mb_strtolower($code)] = true;
                if (isset($sizes[mb_strtolower($size)])) {
                    throw new InvalidArgumentException("Размерът \"{$size}\" на модел \"{$name}\" е въведен два пъти.");
                }
                $sizes[mb_strtolower($size)] = true;

                $rows[] = [
                    'id'    => (int)($rawRow['id'] ?? 0),
                    'size'  => $size,
                    'code'  => $code,
                    'price' => $this->parseVariantPrice_CC((string)($rawRow['price'] ?? ''), "Цена за {$label}"),
                    'stock' => $this->parseVariantStock_CC((string)($rawRow['stock'] ?? '0'), "Наличност за {$label}"),
                ];
            }
            if ($rows === []) {
                throw new InvalidArgumentException("Моделът \"{$name}\" няма нито един ред (размер или код).");
            }
            if (count($rows) > 1 && isset($sizes[''])) {
                throw new InvalidArgumentException("Моделът \"{$name}\" има няколко реда, но един от тях е без размер.");
            }

            $models[] = [
                'id'         => (int)($rawModel['id'] ?? 0),
                'name'       => $name,
                'pic'        => $pic !== '' ? $pic : null,
                'only_model' => false,
                'rows'       => $rows,
            ];
        }

        if ($models === []) {
            throw new InvalidArgumentException('Добавете поне един модел или изберете "Проста стока".');
        }
        return $models;
    }

    /**
     * @throws InvalidArgumentException
     */
    private function parseVariantPrice_CC(string $value, string $label): string
    {
        $value = str_replace(',', '.', trim($value));
        if ($value === '' || !is_numeric($value) || (float)$value < 0 || (float)$value > 9999.99) {
            throw new InvalidArgumentException("{$label}: въведете цена между 0 и 9999.99.");
        }
        return number_format((float)$value, 2, '.', '');
    }

    /**
     * @throws InvalidArgumentException
     */
    private function parseVariantStock_CC(string $value, string $label): int
    {
        $value = trim($value);
        if ($value === '') {
            return 0;
        }
        if (!ctype_digit($value) || (int)$value > 32000) {
            throw new InvalidArgumentException("{$label}: въведете цяло число между 0 и 32000.");
        }
        return (int)$value;
    }

    /**
     * Keeps the item-level numbers in step with its variants: items_main.ready = stock of all visible
     * buyable rows (is_model = 0 or only_model = 1), item_translations.price = the lowest positive price of
     * those rows.
     */
    public function recalcItemFromVariants_CC(int $itemId): void
    {
        $this->db_obj->prepare(
            'UPDATE items_main
             SET ready = (SELECT COALESCE(SUM(instock), 0) FROM item_variants
                          WHERE item_id = :variants_item_id AND (is_model = 0 OR only_model = 1)
                            AND unvisible = 0)
             WHERE id = :item_id'
        )->execute([':variants_item_id' => $itemId, ':item_id' => $itemId]);

        $stmt = $this->db_obj->prepare(
            'SELECT MIN(price) FROM item_variants
             WHERE item_id = :item_id AND (is_model = 0 OR only_model = 1) AND unvisible = 0 AND price > 0'
        );
        $stmt->execute([':item_id' => $itemId]);
        $min = $stmt->fetchColumn();
        if ($min !== false && $min !== null) {
            $this->db_obj->prepare('UPDATE item_translations SET price = :price WHERE item_id = :item_id')
                ->execute([':price' => $min, ':item_id' => $itemId]);
        }
    }

    /**
     * Get full item data for the WMS edit form.
     * Returns main info + BG and EN translations + file names + videos + filter value ids.
     *
     * @param  int $id  items_main.id
     * @return array|null  null if not found or deleted
     */
    public function getItemFullById_CC(int $id): ?array
    {
        // Main row
        $stmt = $this->db_obj->prepare(
            "SELECT id, code, category, brand, ready, preorder_date, position, unvisible
             FROM items_main WHERE id = ?"
        );
        $stmt->execute([$id]);
        $main = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$main || $main['unvisible']) {
            return null;
        }

        // Translations
        $stmt2 = $this->db_obj->prepare(
            "SELECT lang, name, description, text, plain_text, url, price,
                    recommended, bestsellers, is_active
             FROM item_translations WHERE item_id = ?"
        );
        $stmt2->execute([$id]);
        $translations = [];
        foreach ($stmt2->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $translations[$row['lang']] = $row;
        }

        // Files
        $stmt3 = $this->db_obj->prepare(
            "SELECT application, file_name FROM files WHERE id_items = ?"
        );
        $stmt3->execute([$id]);
        $files = [];
        foreach ($stmt3->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $files[$row['application']] = $row['file_name'];
        }

        return [
            'main'         => $main,
            'translations' => $translations,
            'files'        => $files,
            'videos'       => $this->getItemVideos_CC($id),
            'filter_map'   => $this->getItemFilterMap_CC($id),
        ];
    }

    /**
     * Get all filter groups for a category, with their active filter values.
     * Used in WMS item add/edit forms to build the filter checkboxes interface.
     *
     * @param  int $categoryId
     * @return array  Array of groups, each with 'group' => [...] and 'values' => [...]
     */
    public function getFilterGroupsForCategory_CC(int $categoryId): array
    {
        // Both language columns are fetched so WMS can display BG name in the admin UI.
        // Groups with code 'shop' or 'price' are virtual (they map to item_translations
        // fields, not item_filter_map) and must not appear in the WMS filter selector.
        $gStmt = $this->db_obj->prepare(
            "SELECT id, name_bg, name_en, slug_bg, slug_en
             FROM filter_groups
             WHERE category_id = ? AND is_active = 1
               AND name_bg != 'Ценови диапазон'
             ORDER BY sort_order ASC"
        );
        $gStmt->execute([$categoryId]);
        $groups = $gStmt->fetchAll(PDO::FETCH_ASSOC);

        $vStmt = $this->db_obj->prepare(
            "SELECT id, name_bg, name_en, slug_bg, slug_en
             FROM filter_values
             WHERE group_id = ? AND is_active = 1 AND (name_bg != 'Нови артикули' AND name_bg != 'Препоръчани' AND name_bg != 'Най-продавани')
             ORDER BY sort_order ASC"
        );

        $result = [];
        foreach ($groups as $g) {
            // Expose a single 'name' key: prefer BG for admin display, fall back to EN
            $g['name'] = $g['name_bg'] !== '' ? $g['name_bg'] : $g['name_en'];
            $g['slug'] = $g['slug_bg'] !== '' ? $g['slug_bg'] : $g['slug_en'];

            $vStmt->execute([(int)$g['id']]);
            $values = $vStmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($values as &$v) {

                $v['name'] = $v['name_bg'] !== '' ? $v['name_bg'] : $v['name_en'];
                $v['slug'] = $v['slug_bg'] !== '' ? $v['slug_bg'] : $v['slug_en'];
            }
            unset($v);

            $result[] = [
                'group'  => $g,
                'values' => $values,
            ];
        }
        return $result;
    }

    /**
     * Save multiple additional product images (application = 'pic').
     * Validates dimensions and file size for each image.
     * Guarantees filename uniqueness within the item (across ALL file types).
     *
     * @param  int   $itemId
     * @param  array $files   Normalised $_FILES sub-array, e.g. $_FILES['additional_pics']
     *                        Must be in the PHP multi-upload format (each key is an array).
     * @return array{saved:int, errors:string[], final:array<int,string>}  final = stored file name by position
     */
    public function saveItemAdditionalPics_CC(int $itemId, array $files): array
    {
        $saved  = 0;
        $errors = [];
        // Final stored file name by position in the upload (position i = $files['name'][i]); rejected files are missing
        $final  = [];

        // Fetch all filenames already stored for this item to guarantee uniqueness
        $stmt = $this->db_obj->prepare(
            "SELECT file_name FROM files WHERE id_items = ?"
        );
        $stmt->execute([$itemId]);
        $existingNames = array_flip($stmt->fetchAll(PDO::FETCH_COLUMN));

        $count = is_array($files['tmp_name']) ? count($files['tmp_name']) : 0;
        // Track names added in this batch (prevent duplicates within the same upload)
        $batchNames = [];

        for ($i = 0; $i < $count; $i++) {
            $tmpPath  = (string)($files['tmp_name'][$i] ?? '');
            $origName = (string)($files['name'][$i]     ?? '');
            $fileSize = (int)($files['size'][$i]         ?? 0);
            $error    = (int)($files['error'][$i]        ?? UPLOAD_ERR_NO_FILE);

            if ($error === UPLOAD_ERR_NO_FILE || $tmpPath === '' || !is_uploaded_file($tmpPath)) {
                continue;
            }
            if ($error !== UPLOAD_ERR_OK) {
                $errors[] = 'Файл "' . $origName . '": грешка при качване (код ' . $error . ').';
                continue;
            }

            // Size limit: 1 MB
            if ($fileSize > 1_048_576) {
                $errors[] = 'Файл "' . $origName . '": размерът надвишава 1 MB.';
                continue;
            }

            // Dimension check: min 200 px, max 1024 px on both sides
            [$w, $h] = @getimagesize($tmpPath) ?: [0, 0];
            if ($w < 200 || $h < 200) {
                $errors[] = 'Файл "' . $origName . '": снимката е по-малка от 200x200 пиксела (' . $w . 'x' . $h . ').';
                continue;
            }
            if ($w > 1024 || $h > 1024) {
                $errors[] = 'Файл "' . $origName . '": снимката надвишава 1024x1024 пиксела (' . $w . 'x' . $h . ').';
                continue;
            }

            // Build safe unique filename
            $safeName = preg_replace('/[^a-zA-Z0-9._-]/', '_', basename($origName));
            $base     = pathinfo($safeName, PATHINFO_FILENAME);
            $ext      = pathinfo($safeName, PATHINFO_EXTENSION);
            $candidate = $safeName;
            $suffix    = 2;
            while (isset($existingNames[$candidate]) || isset($batchNames[$candidate])) {
                $candidate = $base . '_' . $suffix . ($ext !== '' ? '.' . $ext : '');
                $suffix++;
            }
            $finalName = $candidate;

            // Move file to storage
            $dir = $_SERVER['DOCUMENT_ROOT'] . "/items_pic/{$itemId}";
            if (!is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
            if (!move_uploaded_file($tmpPath, $dir . '/' . $finalName)) {
                $errors[] = 'Файл "' . $origName . '": неуспешно записване на диска.';
                continue;
            }

            // Insert DB record
            $ins = $this->db_obj->prepare(
                "INSERT INTO files (id_items, application, file_name, time)
                 VALUES (:id_items, 'pic', :file_name, :time)"
            );
            $ins->execute([
                ':id_items'  => $itemId,
                ':file_name' => $finalName,
                ':time'      => date('Y-m-d H:i:s'),
            ]);

            $existingNames[$finalName] = true;
            $batchNames[$finalName]    = true;
            $final[$i]                 = $finalName;
            $saved++;
        }

        return ['saved' => $saved, 'errors' => $errors, 'final' => $final];
    }

    // ══════════════════════════════════════════════════════════════════════════
    // END WMS Admin Methods
    // ══════════════════════════════════════════════════════════════════════════

    public function searchSite_CC(string $term, int $limit = 12): array
    {
        $lang      = defined('SITE_LANG') ? SITE_LANG : 'en';
        $slugCol   = self::langCols_CC()['slug']; // slug_en or slug_bg
        $results   = [];

        // Sanitise term: remove FULLTEXT special chars, then append wildcard
        $ftTerm  = preg_replace('/[+\-><()~*"@]+/', ' ', $term);
        $ftTerm  = trim(preg_replace('/\s+/', ' ', $ftTerm) ?? $ftTerm);
        $ftQuery = $ftTerm . '*';  // Boolean mode wildcard

        // ── Query 1: products by name + plain_text (FULLTEXT) ─────────────────
        // Images are in files table (application='miniPic'), item URL needs category slug
        $sql = $this->db_obj->prepare(
            "SELECT im.id,
                    it.name,
                    it.url                                          AS item_url,
                    m.{$slugCol}                                    AS cat_slug,
                    f.file_name,
                    MATCH(it.name, it.plain_text) AGAINST (? IN BOOLEAN MODE) * 1.2 AS score
             FROM item_translations AS it
             JOIN items_main AS im  ON im.id       = it.item_id
             JOIN menu AS m         ON m.id         = im.category
             LEFT JOIN files AS f   ON f.id_items   = im.id AND f.application = 'miniPic'
             WHERE it.lang      = ?
               AND it.is_active = 1
               AND im.unvisible = 0
               AND MATCH(it.name, it.plain_text) AGAINST (? IN BOOLEAN MODE)
             GROUP BY im.id
             ORDER BY score DESC
             LIMIT 8"
        );
        $sql->execute([$ftQuery, $lang, $ftQuery]);
        foreach ($sql->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $imgPath = $row['file_name']
                ? '/items_pic/' . $row['id'] . '/' . $row['file_name']
                : '';
            $results[] = [
                'type'  => 'item',
                'name'  => $row['name'],
                'url'   => '/' . $row['cat_slug'] . '/' . $row['item_url'],
                'img'   => $imgPath,
                'score' => (float) $row['score'],
            ];
        }

        // ── Query 2: products by SKU code prefix (exact prefix match) ─────────
        $sql2 = $this->db_obj->prepare(
            "SELECT im.id,
                    it.name,
                    it.url       AS item_url,
                    m.{$slugCol} AS cat_slug,
                    f.file_name,
                    1.8          AS score
             FROM items_main AS im
             JOIN item_translations AS it ON it.item_id = im.id AND it.lang = ?
             JOIN menu AS m               ON m.id       = im.category
             LEFT JOIN files AS f         ON f.id_items = im.id AND f.application = 'miniPic'
             WHERE im.code    LIKE ?
               AND it.is_active = 1
               AND im.unvisible = 0
             GROUP BY im.id
             LIMIT 4"
        );
        $sql2->execute([$lang, $term . '%']);
        foreach ($sql2->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $fullUrl = '/' . $row['cat_slug'] . '/' . $row['item_url'];
            // Avoid duplicates from Query 1
            $alreadyIn = false;
            foreach ($results as $r) {
                if ($r['url'] === $fullUrl) {
                    $alreadyIn = true;
                    break;
                }
            }
            if (!$alreadyIn) {
                $imgPath = $row['file_name']
                    ? '/items_pic/' . $row['id'] . '/' . $row['file_name']
                    : '';
                $results[] = [
                    'type'  => 'item',
                    'name'  => $row['name'],
                    'url'   => $fullUrl,
                    'img'   => $imgPath,
                    'score' => 1.8,
                ];
            }
        }

        // ── Query 3: pages and stories from object table ───────────────────────
        $sql3 = $this->db_obj->prepare(
            "SELECT id, title, url, type,
                    MATCH(title, plain_text) AGAINST (? IN BOOLEAN MODE) AS score
             FROM object
             WHERE language = ?
               AND del      = '0'
               AND type     IN (1, 2)
               AND MATCH(title, plain_text) AGAINST (? IN BOOLEAN MODE)
             ORDER BY score DESC
             LIMIT 5"
        );
        $sql3->execute([$ftQuery, $lang, $ftQuery]);
        foreach ($sql3->fetchAll(PDO::FETCH_ASSOC) as $row) {

            if ((float)$row['score'] < 1) {
                continue;
            }
            $prefix = (int) $row['type'] === 2 ? '/stories/' : '/';
            $results[] = [
                'type'  => (int) $row['type'] === 2 ? 'story' : 'page',
                'name'  => $row['title'],
                'url'   => $prefix . ltrim($row['url'], '/'),
                'img'   => '',
                'score' => (float) $row['score'],
            ];
        }

        // ── Sort all results by score descending ───────────────────────────────
        usort($results, static fn(array $a, array $b) => $b['score'] <=> $a['score']);

        return array_slice($results, 0, $limit);
    }

    /**
     * Clean a search term for FULLTEXT BOOLEAN MODE and add the prefix wildcard.
     * Returns '' when nothing searchable is left (the term was only special characters).
     */
    private function searchFtQuery_CC(string $term): string
    {
        $ftTerm = preg_replace('/[+\-><()~*"@]+/', ' ', $term);
        $ftTerm = trim(preg_replace('/\s+/', ' ', (string)$ftTerm));
        return $ftTerm === '' ? '' : $ftTerm . '*';
    }

    /**
     * Products for the /search page: name/plain_text FULLTEXT or SKU prefix.
     * Best match first (SKU prefix = 1.8, FULLTEXT = relevance * 1.2), then newest.
     * Same row shape as getItemsByBrand_CC(), so the product card markup is shared.
     */
    public function searchItemsPage_CC(string $term, int $limit, int $offset): array
    {
        $ftQuery = $this->searchFtQuery_CC($term);
        if ($ftQuery === '') {
            return [];
        }
        $lang        = defined('SITE_LANG') ? SITE_LANG : 'en';
        $menuSlugCol = self::langCols_CC()['slug'];
        $skuLike     = addcslashes($term, '%_\\') . '%';

        $sql = $this->db_obj->prepare(
            "SELECT im.id,
                    it.name,
                    it.price,
                    b.name AS brand_name,
                    it.url,
                    f.file_name,
                    im.ready,
                    m.{$menuSlugCol} AS category_name,
                    im.preorder_date
             FROM items_main AS im
             INNER JOIN item_translations AS it
                 ON it.item_id = im.id AND it.lang = ?
             INNER JOIN brands AS b ON im.brand = b.id
             INNER JOIN files AS f
                 ON im.id = f.id_items AND f.application = 'miniPic'
             INNER JOIN menu AS m ON im.category = m.id
             WHERE im.unvisible = 0
               AND it.is_active = 1
               AND (MATCH(it.name, it.plain_text) AGAINST (? IN BOOLEAN MODE)
                    OR im.code LIKE ?)
             GROUP BY im.id
             ORDER BY GREATEST(
                          MATCH(it.name, it.plain_text) AGAINST (? IN BOOLEAN MODE) * 1.2,
                          IF(im.code LIKE ?, 1.8, 0)
                      ) DESC,
                      im.id DESC
             LIMIT ? OFFSET ?"
        );
        $sql->bindValue(1, $lang);
        $sql->bindValue(2, $ftQuery);
        $sql->bindValue(3, $skuLike);
        $sql->bindValue(4, $ftQuery);
        $sql->bindValue(5, $skuLike);
        $sql->bindValue(6, $limit, PDO::PARAM_INT);
        $sql->bindValue(7, $offset, PDO::PARAM_INT);
        $sql->execute();

        $items = [];
        foreach ($sql as $row) {
            $items[] = [
                'id'            => $row[0],
                'name'          => $row[1],
                'price'         => (float)$row[2],
                'brand'         => $row[3],
                'url'           => $row[4],
                'pic'           => $row[5],
                'ready'         => (int)$row[6],
                'category_name' => (string)($row[7] ?? ''),
                'preorder_date' => self::activePreorderDate_CC($row[8] ?? null),
            ];
        }
        return $items;
    }

    /**
     * Number of products found for the /search page (same conditions as searchItemsPage_CC()).
     */
    public function countSearchItems_CC(string $term): int
    {
        $ftQuery = $this->searchFtQuery_CC($term);
        if ($ftQuery === '') {
            return 0;
        }
        $lang    = defined('SITE_LANG') ? SITE_LANG : 'en';
        $skuLike = addcslashes($term, '%_\\') . '%';

        $sql = $this->db_obj->prepare(
            "SELECT COUNT(DISTINCT im.id)
             FROM items_main AS im
             INNER JOIN item_translations AS it
                 ON it.item_id = im.id AND it.lang = ?
             INNER JOIN brands AS b ON im.brand = b.id
             INNER JOIN files AS f
                 ON im.id = f.id_items AND f.application = 'miniPic'
             INNER JOIN menu AS m ON im.category = m.id
             WHERE im.unvisible = 0
               AND it.is_active = 1
               AND (MATCH(it.name, it.plain_text) AGAINST (? IN BOOLEAN MODE)
                    OR im.code LIKE ?)"
        );
        $sql->execute([$lang, $ftQuery, $skuLike]);
        return (int)$sql->fetchColumn();
    }

    /**
     * Pages and stories (object table) matching the term, for the /search page.
     * No score cut-off: every FULLTEXT match is returned, best first.
     *
     * @return array<int, array{type:string, name:string, url:string}>
     */
    public function searchPages_CC(string $term, int $limit = 20): array
    {
        $ftQuery = $this->searchFtQuery_CC($term);
        if ($ftQuery === '') {
            return [];
        }
        $lang = defined('SITE_LANG') ? SITE_LANG : 'en';

        $sql = $this->db_obj->prepare(
            "SELECT title, url, type
             FROM object
             WHERE language = ?
               AND del      = '0'
               AND type     IN (1, 2)
               AND MATCH(title, plain_text) AGAINST (? IN BOOLEAN MODE)
             ORDER BY MATCH(title, plain_text) AGAINST (? IN BOOLEAN MODE) DESC
             LIMIT ?"
        );
        $sql->bindValue(1, $lang);
        $sql->bindValue(2, $ftQuery);
        $sql->bindValue(3, $ftQuery);
        $sql->bindValue(4, $limit, PDO::PARAM_INT);
        $sql->execute();

        $out = [];
        foreach ($sql->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $isStory = (int)$row['type'] === 2;
            $out[] = [
                'type' => $isStory ? 'story' : 'page',
                'name' => $row['title'],
                'url'  => ($isStory ? '/stories/' : '/') . ltrim((string)$row['url'], '/'),
            ];
        }
        return $out;
    }

    /**
     * Total number of matches (products + pages/stories) for the "See all N results" dropdown row.
     */
    public function countSearchAll_CC(string $term): int
    {
        return $this->countSearchItems_CC($term) + count($this->searchPages_CC($term, 20));
    }

    // ── "Did you mean ...?" for searches with no results ──────────────────────

    /**
     * Latin "skeleton" of a word, used only to compare spellings: Cyrillic is transliterated,
     * then letters that sound alike are folded (c/q->k, y/j->i, w->v, ph->f, ck->k) and double
     * letters are collapsed. "Spyderco", "Spyderko" and "спайдерко" give nearly the same skeleton.
     */
    private static function searchSkeleton_CC(string $word): string
    {
        static $cyr = [
            'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'е' => 'e', 'ж' => 'zh',
            'з' => 'z', 'и' => 'i', 'й' => 'y', 'к' => 'k', 'л' => 'l', 'м' => 'm', 'н' => 'n',
            'о' => 'o', 'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't', 'у' => 'u', 'ф' => 'f',
            'х' => 'h', 'ц' => 'ts', 'ч' => 'ch', 'ш' => 'sh', 'щ' => 'sht', 'ъ' => 'a',
            'ь' => 'y', 'ю' => 'yu', 'я' => 'ya',
        ];
        $w = strtr(mb_strtolower($word, 'UTF-8'), $cyr);
        $w = preg_replace('/[^a-z0-9]+/', '', $w) ?? '';
        $w = strtr($w, ['ph' => 'f', 'ck' => 'k']);
        $w = strtr($w, ['c' => 'k', 'q' => 'k', 'y' => 'i', 'j' => 'i', 'w' => 'v', 'x' => 'ks']);
        return preg_replace('/(.)\1+/', '$1', $w) ?? $w;
    }

    /**
     * Split a text into dictionary words: at least 3 characters and at least one letter.
     *
     * @return string[]
     */
    private static function searchWords_CC(string $text): array
    {
        $out = [];
        foreach (preg_split('/[\s,;:\/()]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $raw) {
            $w = preg_replace('/^[^\p{L}\p{N}]+|[^\p{L}\p{N}]+$/u', '', $raw) ?? '';
            if (mb_strlen($w, 'UTF-8') >= 3 && preg_match('/\p{L}/u', $w)) {
                $out[] = $w;
            }
        }
        return $out;
    }

    /**
     * Dictionary for spelling suggestions: brand names, blade steels and words of the product
     * names (current site language). Cached in a temp file WITHOUT an expiry time: the file is
     * deleted by clearSearchDictionary_CC() whenever a product, a brand or a blade steel is
     * saved in the WMS, and the next search with no results builds a new one.
     *
     * @return array<string, array{w:string, s:string, f:int}>  lower-case word => display form,
     *         skeleton, weight (brands 50, blade steels 20, product-name words 1 per use)
     */
    private function getSearchDictionary_CC(): array
    {
        $lang = defined('SITE_LANG') ? SITE_LANG : 'en';
        $file = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sas_search_dict_' . md5(__DIR__ . $lang) . '.json';
        if (is_file($file)) {
            $cached = json_decode((string)file_get_contents($file), true);
            if (is_array($cached) && $cached !== []) {
                return $cached;
            }
        }

        $dict = [];
        $add = static function (string $text, int $weight) use (&$dict): void {
            foreach (self::searchWords_CC($text) as $w) {
                $key = mb_strtolower($w, 'UTF-8');
                if (isset($dict[$key])) {
                    $dict[$key]['f'] += $weight;
                    continue;
                }
                $skeleton = self::searchSkeleton_CC($w);
                if (strlen($skeleton) >= 3) {
                    $dict[$key] = ['w' => $w, 's' => $skeleton, 'f' => $weight];
                }
            }
        };

        foreach ($this->db_obj->query("SELECT name FROM brands WHERE del = 0")->fetchAll(PDO::FETCH_COLUMN) as $name) {
            $add((string)$name, 50);
        }
        $steelNameCol = self::langCols_CC()['name']; // name_en or name_bg
        foreach ($this->db_obj->query(
            "SELECT fv.{$steelNameCol}
             FROM filter_values AS fv
             JOIN filter_groups AS fg ON fg.id = fv.group_id
             WHERE fg.code = 'blade_steel' AND fg.is_active = 1 AND fv.is_active = 1"
        )->fetchAll(PDO::FETCH_COLUMN) as $name) {
            $add((string)$name, 20);
        }
        $stmt = $this->db_obj->prepare(
            "SELECT it.name
             FROM item_translations AS it
             JOIN items_main AS im ON im.id = it.item_id
             WHERE it.lang = ? AND it.is_active = 1 AND im.unvisible = 0"
        );
        $stmt->execute([$lang]);
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $name) {
            $add((string)$name, 1);
        }

        @file_put_contents($file, json_encode($dict, JSON_UNESCAPED_UNICODE), LOCK_EX);
        return $dict;
    }

    /**
     * Delete the cached spelling dictionaries of ALL sites (.eu and .bg: one file per site and
     * language in the temp folder). Call it AFTER the data was saved (after the commit).
     * The next search with no results builds a new dictionary from the database.
     */
    public function clearSearchDictionary_CC(): void
    {
        foreach (glob(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sas_search_dict_*.json') ?: [] as $file) {
            @unlink($file);
        }
    }

    /**
     * "Did you mean" for a search that found nothing. Every word that is not a known word is
     * replaced by the closest dictionary word (Levenshtein on the skeletons: 1 mistake for
     * short words, 2 for longer; ties go to the heavier word). Returns null when nothing was
     * changed, or when the corrected search would find nothing too.
     */
    public function suggestSearchTerm_CC(string $term): ?string
    {
        // A spelling hint is optional: any failure here must never break the search page
        try {
            $dict = $this->getSearchDictionary_CC();
        } catch (Throwable $e) {
            return null;
        }
        if ($dict === []) {
            return null;
        }

        $changed = false;
        $out     = [];
        foreach (preg_split('/\s+/u', trim($term), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $lower    = mb_strtolower($word, 'UTF-8');
            $skeleton = self::searchSkeleton_CC($word);
            if (isset($dict[$lower]) || strlen($skeleton) < 3) {
                $out[] = $word;
                continue;
            }
            $maxDist  = strlen($skeleton) <= 5 ? 1 : 2;
            $best     = null;
            $bestDist = 99;
            $bestW    = 0;
            foreach ($dict as $entry) {
                if (abs(strlen($entry['s']) - strlen($skeleton)) > $maxDist) {
                    continue;
                }
                $dist = levenshtein($skeleton, $entry['s']);
                if ($dist > $maxDist) {
                    continue;
                }
                if ($dist < $bestDist || ($dist === $bestDist && $entry['f'] > $bestW)) {
                    $best     = $entry['w'];
                    $bestDist = $dist;
                    $bestW    = $entry['f'];
                }
            }
            if ($best !== null && mb_strtolower($best, 'UTF-8') !== $lower) {
                $out[]   = $best;
                $changed = true;
            } else {
                $out[] = $word;
            }
        }

        if (!$changed) {
            return null;
        }
        $suggestion = implode(' ', $out);
        // Never offer a dead end: the corrected search must find something
        return $this->countSearchAll_CC($suggestion) > 0 ? $suggestion : null;
    }

    // ══════════════════════════════════════════════════════════════════════════
    // BRAND MANAGEMENT (_CC methods)
    // ══════════════════════════════════════════════════════════════════════════

    /**
     * All active brands ordered by name.
     * Does NOT select blob columns (logo_content, catalog_content).
     *
     * @return array<int, array{id:int, name:string, slug:string, link:string, logo_name:string}>
     */
    public function getAllBrands_CC(): array
    {
        $stmt = $this->db_obj->prepare(
            "SELECT id, name, slug, link, logo_name
             FROM brands
             WHERE del = 0
             ORDER BY ID DESC"
        );
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Single active brand by ID.
     *
     * @return array{id:int, name:string, slug:string, link:string, logo_name:string}|null
     */
    public function getBrandById_CC(int $id): ?array
    {
        $stmt = $this->db_obj->prepare(
            "SELECT id, name, slug, link, logo_name
             FROM brands
             WHERE id = ? AND del = 0
             LIMIT 1"
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Build a URL-safe slug from any string.
     * Strips non-ASCII, lowercases, collapses spaces/hyphens.
     */
    public function generateBrandSlug_CC(string $name): string
    {
        $slug = mb_strtolower($name, 'UTF-8');
        $slug = preg_replace('/[^a-z0-9\s-]/i', '', $slug) ?? '';
        $slug = trim(preg_replace('/[\s-]+/', '-', $slug) ?? '', '-');
        return $slug !== '' ? $slug : 'brand';
    }

    /**
     * Return a slug that does not already exist in the brands table.
     * Appends -2, -3 … until unique.
     */
    public function uniqueBrandSlug_CC(string $base, ?int $excludeId = null): string
    {
        $slug = $base;
        $i    = 2;
        while (true) {
            $stmt = $this->db_obj->prepare(
                "SELECT id FROM brands WHERE slug = ? AND id != ? LIMIT 1"
            );
            $stmt->execute([$slug, $excludeId ?? 0]);
            if (!$stmt->fetch()) {
                break;
            }
            $slug = $base . '-' . $i++;
        }
        return $slug;
    }

    /**
     * Insert a new brand row. Logo columns are set to empty — call updateBrandLogo_CC after upload.
     *
     * @return int|false  New brand ID on success, false on failure.
     */
    public function insertBrand_CC(string $name, string $slug, string $link): int|false
    {
        $stmt = $this->db_obj->prepare(
            "INSERT INTO brands (name, slug, link, logo_name, logo_type, logo_size, catalog_name, catalog_type, catalog_size)
             VALUES (?, ?, ?, '', '', 0, '', '', 0)"
        );
        if (!$stmt->execute([$name, $slug, $link])) {
            return false;
        }
        return (int)$this->db_obj->lastInsertId();
    }

    /**
     * Update brand name, slug and website link.
     */
    public function updateBrand_CC(int $id, string $name, string $slug, string $link): bool
    {
        $stmt = $this->db_obj->prepare(
            "UPDATE brands SET name = ?, slug = ?, link = ? WHERE id = ?"
        );
        return $stmt->execute([$name, $slug, $link, $id]);
    }

    /**
     * Update logo metadata columns after a successful file upload.
     */
    public function updateBrandLogo_CC(int $id, string $logoName, string $logoType, int $logoSize): bool
    {
        $stmt = $this->db_obj->prepare(
            "UPDATE brands SET logo_name = ?, logo_type = ?, logo_size = ? WHERE id = ?"
        );
        return $stmt->execute([$logoName, $logoType, $logoSize, $id]);
    }

    /**
     * Soft-delete a brand (sets del = 1).
     */
    public function softDeleteBrand_CC(int $id): bool
    {
        $stmt = $this->db_obj->prepare("UPDATE brands SET del = 1 WHERE id = ?");
        return $stmt->execute([$id]);
    }

    /**
     * Resize an uploaded image to max $maxWidth px (preserving aspect ratio)
     * and save it as WebP at $destPath.
     *
     * Supports JPEG, PNG, GIF, WEBP source formats (not SVG).
     * WebP quality is fixed at 85.
     *
     * @param string $tmpPath   Uploaded temp file path (from $_FILES['x']['tmp_name'])
     * @param string $destPath  Full destination path including filename (must end in .webp)
     * @param int    $maxWidth  Maximum output width in pixels
     * @return bool             True on success
     */
    public function resizeAndConvertToWebp_CC(string $tmpPath, string $destPath, int $maxWidth = 100): bool
    {
        $info = @getimagesize($tmpPath);
        if ($info === false) {
            return false;
        }

        [$origWidth, $origHeight, $type] = $info;

        $src = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($tmpPath),
            IMAGETYPE_PNG  => @imagecreatefrompng($tmpPath),
            IMAGETYPE_GIF  => @imagecreatefromgif($tmpPath),
            IMAGETYPE_WEBP => @imagecreatefromwebp($tmpPath),
            default        => false,
        };

        if ($src === false) {
            return false;
        }

        // Calculate target dimensions maintaining aspect ratio
        if ($origWidth > $maxWidth) {
            $newWidth  = $maxWidth;
            $newHeight = (int)round($origHeight * ($maxWidth / $origWidth));
        } else {
            $newWidth  = $origWidth;
            $newHeight = $origHeight;
        }

        $dest = imagecreatetruecolor($newWidth, $newHeight);
        if ($dest === false) {
            imagedestroy($src);
            return false;
        }

        // Preserve transparency (PNG/GIF sources)
        imagealphablending($dest, false);
        imagesavealpha($dest, true);

        imagecopyresampled($dest, $src, 0, 0, 0, 0, $newWidth, $newHeight, $origWidth, $origHeight);

        $ok = imagewebp($dest, $destPath, 95);

        imagedestroy($src);
        imagedestroy($dest);

        return $ok;
    }

    // ── Carousel slides ────────────────────────────────────────────────────────

    /**
     * Convert an image to WebP at full original resolution (no resize).
     * Used for large carousel images (min 1920×600 px).
     * If the source is already WebP, the file is copied directly.
     */
    public function convertImageToWebp_CC(string $tmpPath, string $destPath, int $quality = 90): bool
    {
        $info = @getimagesize($tmpPath);
        if ($info === false) {
            return false;
        }

        [, , $type] = $info;

        if ($type === IMAGETYPE_WEBP) {
            return copy($tmpPath, $destPath);
        }

        $src = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($tmpPath),
            IMAGETYPE_PNG  => @imagecreatefrompng($tmpPath),
            IMAGETYPE_GIF  => @imagecreatefromgif($tmpPath),
            default        => false,
        };

        if ($src === false) {
            return false;
        }

        $ok = imagewebp($src, $destPath, $quality);
        imagedestroy($src);
        return $ok;
    }

    /**
     * All non-deleted carousel slides for a language, ordered by sort_order.
     */
    public function getAllCarouselSlides_CC(string $lang): array
    {
        $stmt = $this->db_obj->prepare(
            'SELECT id, lang, image, main_text, second_text, items_url, sort_order, is_active, created_at
             FROM carousel_pictures
             WHERE lang = ? AND del = 0 AND is_active=1
             ORDER BY sort_order ASC, id ASC'
        );
        $stmt->execute([$lang]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Single non-deleted carousel slide by ID.
     */
    public function getCarouselSlideById_CC(int $id): ?array
    {
        $stmt = $this->db_obj->prepare(
            'SELECT id, lang, image, main_text, second_text, items_url, sort_order, is_active
             FROM carousel_pictures
             WHERE id = ? AND del = 0'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Count non-deleted carousel slides for a language.
     * Pass $excludeId to skip the current slide (used on edit page).
     */
    public function countCarouselSlides_CC(string $lang, ?int $excludeId = null): int
    {
        if ($excludeId !== null) {
            $stmt = $this->db_obj->prepare(
                'SELECT COUNT(*) FROM carousel_pictures WHERE lang = ? AND del = 0 AND id != ?'
            );
            $stmt->execute([$lang, $excludeId]);
        } else {
            $stmt = $this->db_obj->prepare(
                'SELECT COUNT(*) FROM carousel_pictures WHERE lang = ? AND del = 0'
            );
            $stmt->execute([$lang]);
        }
        return (int)$stmt->fetchColumn();
    }

    /**
     * Shift sort_order +1 for all non-deleted slides in $lang with sort_order >= $fromSortOrder.
     * Pass $excludeId to skip the slide being repositioned.
     * Used when inserting or moving a slide to an earlier position.
     */
    public function shiftCarouselSortOrder_CC(string $lang, int $fromSortOrder, ?int $excludeId = null): void
    {
        if ($excludeId !== null) {
            $stmt = $this->db_obj->prepare(
                'UPDATE carousel_pictures
                 SET sort_order = sort_order + 1
                 WHERE lang = ? AND del = 0 AND sort_order >= ? AND id != ?'
            );
            $stmt->execute([$lang, $fromSortOrder, $excludeId]);
        } else {
            $stmt = $this->db_obj->prepare(
                'UPDATE carousel_pictures
                 SET sort_order = sort_order + 1
                 WHERE lang = ? AND del = 0 AND sort_order >= ?'
            );
            $stmt->execute([$lang, $fromSortOrder]);
        }
    }

    /**
     * Shift sort_order -1 for slides in the range ($fromSortOrder, $toSortOrder].
     * Used when moving a slide to a later position (fills the gap left behind).
     */
    public function shiftCarouselSortOrderDown_CC(string $lang, int $fromSortOrder, int $toSortOrder, int $excludeId): void
    {
        $stmt = $this->db_obj->prepare(
            'UPDATE carousel_pictures
             SET sort_order = sort_order - 1
             WHERE lang = ? AND del = 0 AND sort_order > ? AND sort_order <= ? AND id != ?'
        );
        $stmt->execute([$lang, $fromSortOrder, $toSortOrder, $excludeId]);
    }

    /**
     * Insert a new carousel slide row. Returns the new auto-increment ID or false on failure.
     * Pass an empty string for $image — update it via updateCarouselImage_CC after file processing.
     */
    public function insertCarouselSlide_CC(
        string $lang,
        string $image,
        string $mainText,
        string $secondText,
        string $itemsUrl,
        int $sortOrder,
        int $isActive
    ): int|false {
        $stmt = $this->db_obj->prepare(
            'INSERT INTO carousel_pictures (lang, image, main_text, second_text, items_url, sort_order, is_active)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        if (!$stmt->execute([$lang, $image, $mainText, $secondText, $itemsUrl, $sortOrder, $isActive])) {
            return false;
        }
        return (int)$this->db_obj->lastInsertId();
    }

    /**
     * Update text/order/status fields of an existing carousel slide.
     */
    public function updateCarouselSlide_CC(
        int $id,
        string $mainText,
        string $secondText,
        string $itemsUrl,
        int $sortOrder,
        int $isActive
    ): bool {
        $stmt = $this->db_obj->prepare(
            'UPDATE carousel_pictures
             SET main_text = ?, second_text = ?, items_url = ?, sort_order = ?, is_active = ?
             WHERE id = ? AND del = 0'
        );
        return $stmt->execute([$mainText, $secondText, $itemsUrl, $sortOrder, $isActive, $id]);
    }

    /**
     * Update the image filename column for a carousel slide.
     */
    public function updateCarouselImage_CC(int $id, string $image): bool
    {
        $stmt = $this->db_obj->prepare(
            'UPDATE carousel_pictures SET image = ? WHERE id = ? AND del = 0'
        );
        return $stmt->execute([$image, $id]);
    }

    /**
     * Soft-delete a carousel slide (sets del = 1).
     */
    public function softDeleteCarouselSlide_CC(int $id): bool
    {
        $stmt = $this->db_obj->prepare(
            'UPDATE carousel_pictures SET del = 1 WHERE id = ?'
        );
        return $stmt->execute([$id]);
    }

}

?>