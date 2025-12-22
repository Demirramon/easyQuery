<?php

/**
 * PHP library used to make MySQLi queries simpler and easier to control.
 */
class mysqleq extends mysqli {

	private $easyQueryData  = []; // Stores query data to retrieve info later
	private $statementCache = []; // Stores prepared statements to make repeated queries faster

	/** Facilitates the operations with the database and error control.
	 *
	 * @param string $query String with the query/operation.
	 *
	 * @param array $params Array containing the parameters used in bind_param, or NULL if not required.
	 *                      The first value must be a String representing the type of the variables to bind.
	 *                      The rest of the values are the variables to bind in order.
	 *                      If no parameters have to be binded, a NULL or empty array can be passed.
	 *
	 * @return mixed If a query succeeds and returns something it will be a bidimensional array containing rows, which will contain the column values.
	 *               If a query succeeds but returns nothing it will return an empty array.
	 *               If a writing operation succeeds it will return the number of affected rows. Note that it can be 0 even if it succeeds.
	 *               If the operation fails it will return FALSE.
	 */
	public function easyQuery(string $query, ?array $params = null) {

		// Array containing the current operation's data
		$qdata = [
			"query"         => $query,
			"parameters"    => $params,
			"error"         => "",
			"start"         => microtime(true),
			"end"           => null,
			"time"          => null,
			"affected_rows" => null,
			"insert_id"     => null
		];

		// Tries to keep the connection connected
		try {
			@$this->ping();
		} catch (Exception $e) {
			// Ignore
		}

		// Checking the connection variable
		if ($this->connect_errno > 0) {

			$qdata["error"] .= "Connection error (" . $this->connect_errno . "): " . $this->connect_error;

			$this->easyQueryData[] = $qdata;
			return false;

		}

		// Checking the operation variable
		if ($query == null) {
			$qdata["error"] .= "The query is empty.";
			$this->easyQueryData[] = $qdata;
			return false;
		}

		// Adding a comment for a better debug through phpmyadmin
		//$query .= "\n\n# easyQuery | Usuari executor: " . (isset($_SESSION["user"]) ? $_SESSION["user"] : "(unknown)");

		// Key to work with statement cache
		$statement_key = md5($query);

		// Looks for cached statement. If not found it tries to create a new one and saves it if it succeeds.
		if (array_key_exists($statement_key, $this->statementCache)) $sqlp = $this->statementCache[$statement_key];
		elseif ($sqlp = $this->prepare($query))                      $this->statementCache[$statement_key] = $sqlp;

		// Is the statement prepared?
		if ($sqlp) {

			// Parameter binding
			if (is_array($params) && !empty($params)) {

				// We create the references
				$params_ref = [];
				$params_long_data = [];
				foreach ($params as $key => $value) {
					// No need to reference the parameter types string
					if ($key == 0) {
						$params_ref[$key] = $value;
					} else {
						// Checks if the type is b (blob) and stores the value away
						if ($params[0][$key - 1] == "b") {
							$null = null;
							$params_ref[$key] = &$null;
							$params_long_data[$key - 1] = $value;

						// For all other types, we create a reference
						} else $params_ref[$key] = &$params[$key];
					}
				}

				// bind_param execution
				$bind_param = $sqlp->bind_param(...$params_ref);

				// We run send_long_data for each blob found in the parameters
				if (!empty($params_long_data)) {
					foreach ($params_long_data as $key => $blob) {
						$sqlp->send_long_data($key, (string) $blob);
					}
				}

				// Error control
				if ($bind_param == false) {
					$qdata["error"] .= "Parameters have not been binded: " . mysqli_error($this);
					$this->easyQueryData[] = $qdata;
					return false;
				}

			}

			// We execute the query
			if ($sqlp->execute()) {

				$results = $sqlp->get_result();

			} else {

				// The query could not be executed. We store the details of the error, ending time and return FALSE.

				$qdata["error"] .= "Execute error: " . mysqli_error($this) . " ";
				$qdata["end"]    = microtime(true);
				$qdata["time"]   = $qdata["end"] - $qdata["start"];
				$this->easyQueryData[] = $qdata;
				return false;
			}

		} else {

			// We check if the query doesn't have params. If so, we try a direct query without prepare.
			if (!is_array($params) || empty($params)) {

				if (!($results = $this->query($query, MYSQLI_STORE_RESULT))) {

					// If this fails too, it's an error
					$qdata["error"] .= "Execution error with no prepare: " . $this->error . " ";
					$qdata["end"]    = microtime(true);
					$qdata["time"]   = $qdata["end"] - $qdata["start"];
					$this->easyQueryData[] = $qdata;
					return false;

				}

			// The query should have been prepared but failed. We store the details of the error, ending time and return FALSE.
			} else {

				$qdata["error"] .= "Prepare error: " . $this->error . " ";
				$qdata["end"]    = microtime(true);
				$qdata["time"]   = $qdata["end"] - $qdata["start"];
				$this->easyQueryData[] = $qdata;
				return false;

			}

		}


		// We treat the execution

		if (is_object($results)) $n_rows = $results->num_rows;
		else                     $n_rows = null; // direct query which returns a bool

		// If the number of rows equals NULL it means it was not a SELECT
		if ($n_rows === null) {

			// We save query info and return the number of affected rows

			$affected_rows = $this->affected_rows;
			$insert_id     = $this->insert_id;

			$qdata["end"]           = microtime(true);
			$qdata["time"]          = $qdata["end"] - $qdata["start"];
			$qdata["affected_rows"] = $affected_rows;
			$qdata["insert_id"]     = $insert_id;
			$this->easyQueryData[] = $qdata;

			return $affected_rows;

		// If the number of rows is bigger than zero it means results have been returned
		} elseif ($n_rows > 0) {

			// We put the rows in an array to return it

			$return_array = array();

			while ($row = $results->fetch_assoc()) {
				$return_array[] = $row;
			}

			$results->free_result();

			if (!empty($return_array)) {

				// We store the finish time and return the results
				// We also store an error message (which isn't really an error) to log that everything went well

				$qdata["error"]  = "The function has executed properly and the results were stored.";
				$qdata["end"]    = microtime(true);
				$qdata["time"]   = $qdata["end"] - $qdata["start"];
				$this->easyQueryData[] = $qdata;

				return $return_array;

			} else {

				// If the return array is empty but rows have been returned something went wrong
				// We store an error message and return FALSE

				$qdata["error"] .= "The function returned " . $n_rows . " rows but the results were lost in the process.";
				$qdata["end"]    = microtime(true);
				$qdata["time"]   = $qdata["end"] - $qdata["start"];
				$this->easyQueryData[] = $qdata;
				return false;

			}

		} else {

			$qdata["error"] .= "No results were returned.";
			$qdata["end"]    = microtime(true);
			$qdata["time"]   = $qdata["end"] - $qdata["start"];
			$this->easyQueryData[] = $qdata;
			return []; // To not break iterations

		}

	}


	/** Returns an array with all the data from the last operation (or of the specified operation number).
	 *
	 * @param int $n Number of the operation you want to get data from.
	 *               If NULL, it will return the last operation.
	 *               If TRUE, it will return an array of all operations in this execution.
	 *
	 * @param string $key Key of the array that you want to recover.
	 *                    If NULL it will return an array with all the data of the operation/s.
	 *
	 * @return mixed String or array (multi or one dimensional) depending on the parameters.
	 */
	public function easyQueryData($n = null, $key = null) {

		$max = count($this->easyQueryData) - 1;

		// If $n is NULL it means the last entry will be returned.
		if ($n === null) {

			if ($key === null) {

				return $this->easyQueryData[$max];
			} else {

				if (isset($this->easyQueryData[$max][$key])) return $this->easyQueryData[$max][$key];
				else                                         return null;
			}


			// If $n is TRUE it will return an array with all the data or the data asked for.
		} else if ($n === true) {

			if ($key === null) {

				return $this->easyQueryData;
			} else {

				$array_return = [];

				foreach ($this->easyQueryData as $i => $queryData) {
					if (isset($queryData[$key])) $array_return[] = $queryData[$key];
					else                         $array_return[] = null;
				}

				return $array_return;
			}


			// If $n is a number it will return the data of that operation (or FALSE if it doesn't exist).
		} else if (is_numeric($n)) {

			if ($n > $max || $n < 0) {

				return false;
			} else {

				if ($key === null) {

					return $this->easyQueryData[$n];
				} else {

					if (isset($this->easyQueryData[$n][$key])) return $this->easyQueryData[$n][$key];
					else                                 return null;
				}
			}

			// If no case fits it will return FALSE.
		} else {

			return false;
		}
	}

	/** Returns the error message of the last operation (or the specified one).
	 *
	 * @param int $n Number of the operation of which you want to get the error message from.
	 *               If NULL, it will return the last operation.
	 *               If TRUE, it will return an array of all operations in this execution.
	 *
	 * @return string Error message.
	 */
	public function easyQueryError($n = null) {
		return $this->easyQueryData($n, "error");
	}

	/** Returns the insert ID the last operation (or the specified one).
	 *
	 * @param int $n Number of the operation of which you want to get the error message from.
	 *               If NULL, it will return the last operation.
	 *               If TRUE, it will return an array of all operations in this execution.
	 *
	 * @return int Insert ID
	 */
	public function easyQueryInsertId($n = null) {
		return $this->easyQueryData($n, "insert_id");
	}

	/** Returns the execution time of the last operation (or the specified one).
	 *
	 * @param int $n Number of the operation of which you want to get the execution time from.
	 *               If NULL, it will return the last operation.
	 *               If TRUE, it will return an array of all operations in this execution.
	 *
	 * @return int Time in miliseconds
	 */
	public function easyQueryTime($n = null) {
		return $this->easyQueryData($n, "time");
	}

}